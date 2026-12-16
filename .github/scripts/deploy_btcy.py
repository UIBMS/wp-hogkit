#!/usr/bin/env python3
"""Upload the allowlisted WP HogKit package over encrypted FTPS; leave activation to the site owner."""
import ftplib
import io
import os
import posixpath
import re
import ssl
import socket
import sys
import zipfile
from pathlib import Path
from pathlib import PurePosixPath

EXPECTED_VERSION = "0.0.8"
PLUGIN_FILE = "wp-hogkit/wp-hogkit.php"
PLUGIN_NAME = "WP HogKit - Toolkit for PostHog"


class DeployFailure(Exception):
    """Safe-to-print deployment error."""


class ImplicitFTP_TLS(ftplib.FTP_TLS):
    """FTPS mode for servers that start TLS immediately on connect."""

    def connect(self, host="", port=0, timeout=-999, source_address=None):
        if host:
            self.host = host
        if port:
            self.port = port
        if timeout != -999:
            self.timeout = timeout
        if source_address is not None:
            self.source_address = source_address
        raw = socket.create_connection((self.host, self.port), self.timeout, self.source_address)
        self.af = raw.family
        try:
            self.sock = self.context.wrap_socket(raw, server_hostname=self.host)
        except Exception:
            raw.close()
            raise
        self.file = self.sock.makefile("r", encoding=self.encoding)
        self.welcome = self.getresp()
        return self.welcome


def require(condition, message):
    if not condition:
        raise DeployFailure(message)


def resolve_plugins_path(client, site_root):
    site_root = site_root.rstrip("/")
    home = client.pwd().rstrip("/") or "/"
    candidates = [posixpath.join(site_root, "wp-content", "plugins")]
    if site_root.startswith("/home/eristavi/"):
        relative_site = site_root[len("/home/eristavi/"):]
        candidates.append(posixpath.join(home, relative_site, "wp-content", "plugins"))
    candidates.append(posixpath.join(home, "wp-content", "plugins"))
    for candidate in dict.fromkeys(candidates):
        try:
            client.cwd(candidate)
            return client.pwd()
        except ftplib.error_perm:
            continue
    raise DeployFailure("The FTPS account could not access the configured WordPress installation root.")


def upload_via_ftps(zip_path, host, username, password, remote_path, port):
    host = host.strip()
    remote_path = remote_path.strip().rstrip("/")
    require(
        bool(host) and not re.search(r"[/\\:@?#\s]", host),
        "FTP_HOST must be a hostname without a scheme, path, port, or credentials.",
    )
    require(
        remote_path == "/home/eristavi/btcy.eu",
        "FTP_REMOTE_PATH must match the configured btcy.eu WordPress installation root.",
    )
    try:
        port_number = int(port or "21")
    except ValueError:
        raise DeployFailure("FTP_PORT must be a valid port number.")
    require(1 <= port_number <= 65535, "FTP_PORT must be between 1 and 65535.")

    context = ssl.create_default_context()
    client = ImplicitFTP_TLS(context=context) if port_number == 990 else ftplib.FTP_TLS(context=context)
    stage = "connection or TLS negotiation"
    try:
        client.connect(host, port_number, timeout=30)
        stage = "authentication"
        client.login(username, password)
        stage = "encrypted data channel"
        client.prot_p()
        stage = "remote WordPress path"
        plugins_path = resolve_plugins_path(client, remote_path)
        client.cwd(plugins_path)

        directory_exists = True
        try:
            client.cwd("wp-hogkit")
        except ftplib.error_perm:
            raise DeployFailure("The existing WP HogKit directory was not found. No new plugin directory was created.")

        if directory_exists:
            existing_entry = bytearray()
            try:
                client.retrbinary("RETR wp-hogkit.php", existing_entry.extend)
            except ftplib.all_errors:
                raise DeployFailure("The remote HogKit directory exists but its plugin identity cannot be verified.")
            entry_text = existing_entry.decode("utf-8", "replace")
            plugin_name = re.search(r"^\s*\*\s*Plugin Name:\s*(.+)$", entry_text, re.MULTILINE)
            plugin_version = re.search(r"^\s*\*\s*Version:\s*([0-9.]+)", entry_text, re.MULTILINE)
            require(
                plugin_name is not None and "hogkit" in plugin_name.group(1).lower() and plugin_version is not None,
                "The remote plugin directory does not contain a recognizable WP HogKit entry point.",
            )
            require(
                version_tuple(plugin_version.group(1)) <= version_tuple(EXPECTED_VERSION),
                "A newer WP HogKit version is already present on the server.",
            )

        stage = "file upload and read-back"
        uploaded = 0
        with zipfile.ZipFile(zip_path) as archive:
            for info in sorted(archive.infolist(), key=lambda entry: (entry.filename == PLUGIN_FILE, entry.filename)):
                if info.is_dir():
                    continue
                parts = PurePosixPath(info.filename).parts
                require(
                    len(parts) >= 2
                    and parts[0] == "wp-hogkit"
                    and all(re.fullmatch(r"[A-Za-z0-9_.-]+", part) and part not in {".", ".."} for part in parts),
                    "The package contains an unsafe remote path.",
                )
                client.cwd(plugins_path)
                client.cwd("wp-hogkit")
                for component in parts[1:-1]:
                    try:
                        client.cwd(component)
                    except ftplib.error_perm:
                        client.mkd(component)
                        client.cwd(component)
                content = archive.read(info)
                client.storbinary("STOR " + parts[-1], io.BytesIO(content))
                received = bytearray()
                client.retrbinary("RETR " + parts[-1], received.extend)
                require(bytes(received) == content, "Remote file read-back did not match the package.")
                uploaded += 1
        require(uploaded > 0, "The WP HogKit package contains no files.")
        stage = "final version verification"
        client.cwd(plugins_path)
        client.cwd("wp-hogkit")
        installed_entry = bytearray()
        client.retrbinary("RETR wp-hogkit.php", installed_entry.extend)
        installed_text = installed_entry.decode("utf-8", "replace")
        installed_version = re.search(r"^\s*\*\s*Version:\s*([0-9.]+)", installed_text, re.MULTILINE)
        require(
            installed_version is not None and installed_version.group(1) == EXPECTED_VERSION,
            "The remote WP HogKit entry point did not verify at the expected version.",
        )
        client.quit()
        print(f"FTPS upload and read-back verification: PASS ({uploaded} files)", flush=True)
        return uploaded
    except DeployFailure:
        raise
    except ssl.SSLCertVerificationError as error:
        detail = str(getattr(error, "verify_message", "")).lower()
        if "hostname" in detail or "doesn't match" in detail:
            message = "The FTPS certificate hostname does not match FTP_HOST; use the hostname specified by the hosting provider."
        elif "expired" in detail:
            message = "The FTPS server certificate has expired; the hosting provider must renew it."
        elif "self signed" in detail or "self-signed" in detail or "issuer" in detail:
            message = "The FTPS server certificate chain is not trusted; the hosting provider must supply a valid certificate chain."
        else:
            message = "The FTPS server certificate could not be verified; no credentials were sent and no unencrypted fallback was attempted."
        raise DeployFailure(message)
    except Exception:
        messages = {
            "connection or TLS negotiation": "FTPS connection or TLS negotiation failed; check the host, port and TLS mode.",
            "authentication": "FTPS authentication failed; verify the configured FTP username and password.",
            "encrypted data channel": "FTPS could not secure the data channel; check the server's FTPS configuration.",
            "remote WordPress path": "FTPS could not access the configured WordPress plugin directory.",
            "file upload and read-back": "FTPS file transfer failed; check write and read permissions for the existing plugin directory.",
            "final version verification": "FTPS could not verify the uploaded plugin version; inspect the installation before retrying.",
        }
        raise DeployFailure(messages.get(stage, "FTPS transfer failed; server details were withheld."))
    finally:
        try:
            client.close()
        except Exception:
            pass


def version_tuple(value):
    try:
        return tuple(int(part) for part in value.split("."))
    except (AttributeError, ValueError):
        return (0,)


def main():
    zip_path = Path(os.environ.get("HOGKIT_ZIP", ""))
    ftp_host = os.environ.get("FTP_HOST", "").strip()
    ftp_username = os.environ.get("FTP_USERNAME", "")
    ftp_password = os.environ.get("FTP_PASSWORD", "")
    ftp_remote_path = os.environ.get("FTP_REMOTE_PATH", "").strip()
    ftp_port = os.environ.get("FTP_PORT", "21")

    require(zip_path.is_file(), "The WP HogKit package was not built.")
    required = {
        "FTP_HOST": ftp_host,
        "FTP_USERNAME": ftp_username,
        "FTP_PASSWORD": ftp_password,
        "FTP_REMOTE_PATH": ftp_remote_path,
        "FTP_PORT": ftp_port,
    }
    missing = [key for key, value in required.items() if not value]
    require(
        not missing,
        "GitHub Actions is missing these FTPS settings: " + ", ".join(missing) + ".",
    )
    require(bool(ftp_remote_path), "FTP_REMOTE_PATH is missing from the deployment workflow.")

    with zipfile.ZipFile(zip_path) as archive:
        names = archive.namelist()
        require(bool(names) and all(name.startswith("wp-hogkit/") for name in names), "Unexpected package layout.")
        require(PLUGIN_FILE in names, "The package does not contain the WP HogKit entry point.")
        source = archive.read(PLUGIN_FILE).decode("utf-8", "replace")
        require(
            re.search(r"^ \* Version: 0\.0\.8$", source, re.MULTILINE) is not None,
            "Package version is not 0.0.8.",
        )
        plugin_name = re.search(r"^ \* Plugin Name:\s*(.+)$", source, re.MULTILINE)
        require(
            plugin_name is not None and plugin_name.group(1).strip() == PLUGIN_NAME,
            "The package does not identify itself as WP HogKit.",
        )
    print("Package validation: PASS", flush=True)

    upload_via_ftps(
        zip_path,
        ftp_host,
        ftp_username,
        ftp_password,
        ftp_remote_path,
        ftp_port,
    )


try:
    main()
except DeployFailure as error:
    print("DEPLOYMENT FAILED: " + str(error), flush=True)
    sys.exit(1)
except Exception:
    print("DEPLOYMENT FAILED: unexpected error; details withheld to protect credentials.", flush=True)
    sys.exit(1)
