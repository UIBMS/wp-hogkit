#!/usr/bin/env python3
"""Deploy the allowlisted WP HogKit package over FTPS, then activate it through REST."""
import base64
import ftplib
import io
import json
import os
import posixpath
import re
import ssl
import sys
import urllib.error
import urllib.parse
import urllib.request
import zipfile
from pathlib import Path
from pathlib import PurePosixPath

EXPECTED_VERSION = "0.0.5"
PLUGIN_FILE = "wp-hogkit/wp-hogkit.php"
PLUGIN_NAME = "WP HogKit - Toolkit for PostHog"
MAX_RESPONSE_BYTES = 5_000_000


class DeployFailure(Exception):
    """Safe-to-print deployment error."""


def require(condition, message):
    if not condition:
        raise DeployFailure(message)


class SameSiteRedirect(urllib.request.HTTPRedirectHandler):
    def __init__(self, allowed_hosts, authorization):
        super().__init__()
        self.allowed_hosts = allowed_hosts
        self.authorization = authorization

    def redirect_request(self, req, fp, code, msg, headers, newurl):
        parsed = urllib.parse.urlsplit(newurl)
        if parsed.scheme != "https" or (parsed.hostname or "").lower() not in self.allowed_hosts:
            raise DeployFailure("A redirect outside the verified HTTPS site was refused.")
        new_request = super().redirect_request(req, fp, code, msg, headers, newurl)
        if new_request is not None and self.authorization:
            new_request.add_unredirected_header("Authorization", self.authorization)
        return new_request


def response_body(response):
    body = response.read(MAX_RESPONSE_BYTES + 1)
    if len(body) > MAX_RESPONSE_BYTES:
        raise DeployFailure("WordPress returned a response larger than the safety limit.")
    return body


def perform(opener, authorization, url, method="GET", body=None, headers=None):
    request_headers = {
        "Accept": "application/json, text/html;q=0.9, */*;q=0.8",
        "User-Agent": "WP-HogKit-GitHub-Actions-Deploy/0.0.5",
    }
    if authorization:
        request_headers["Authorization"] = authorization
    if headers:
        request_headers.update(headers)
    request = urllib.request.Request(url, data=body, headers=request_headers, method=method)

    try:
        with opener.open(request, timeout=30) as response:
            return response.status, response.geturl(), response.headers.get("Content-Type", ""), response_body(response)
    except urllib.error.HTTPError as error:
        return error.code, error.geturl(), error.headers.get("Content-Type", ""), response_body(error)
    except DeployFailure:
        raise
    except (urllib.error.URLError, TimeoutError, OSError):
        raise DeployFailure("The HTTPS request failed; response details were withheld.")


def json_request(opener, authorization, url, method="GET", body=None):
    status, _, content_type, response = perform(
        opener,
        authorization,
        url,
        method,
        body,
        {"Content-Type": "application/x-www-form-urlencoded"} if body is not None else None,
    )
    require(status == 200, f"WordPress REST request returned HTTP {status}.")
    require("json" in content_type.lower(), "WordPress REST endpoint did not return JSON.")
    try:
        return json.loads(response)
    except (ValueError, UnicodeError):
        raise DeployFailure("WordPress REST endpoint returned invalid JSON.")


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

    client = ftplib.FTP_TLS(context=ssl.create_default_context())
    try:
        client.connect(host, port_number, timeout=30)
        client.login(username, password)
        client.prot_p()
        plugins_path = resolve_plugins_path(client, remote_path)
        client.cwd(plugins_path)

        directory_exists = True
        try:
            client.cwd("wp-hogkit")
        except ftplib.error_perm:
            directory_exists = False
            client.mkd("wp-hogkit")
            client.cwd("wp-hogkit")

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

        uploaded = 0
        with zipfile.ZipFile(zip_path) as archive:
            for info in archive.infolist():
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
                client.storbinary(
                    "STOR " + parts[-1],
                    io.BytesIO(archive.read(info)),
                )
                uploaded += 1
        require(uploaded > 0, "The WP HogKit package contains no files.")
        client.quit()
        print(f"FTPS upload completed: {uploaded} files", flush=True)
    except DeployFailure:
        raise
    except Exception:
        raise DeployFailure("The FTPS connection or file transfer failed; server details were withheld.")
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
    site = os.environ.get("WP_SITE_URL", "").strip().rstrip("/")
    username = os.environ.get("WP_USERNAME", "")
    app_password = os.environ.get("WP_APPLICATION_PASSWORD", "")
    zip_path = Path(os.environ.get("HOGKIT_ZIP", ""))

    require(bool(site and username and app_password), "Required GitHub Actions credentials are missing.")
    parsed_site = urllib.parse.urlsplit(site)
    require(
        parsed_site.scheme == "https"
        and (parsed_site.hostname or "").lower() in {"btcy.eu", "www.btcy.eu"}
        and not parsed_site.username
        and not parsed_site.password
        and not parsed_site.query
        and not parsed_site.fragment,
        "WP_SITE_URL must point to the HTTPS btcy.eu site.",
    )
    require(zip_path.is_file(), "The WP HogKit package was not built.")
    allowed_hosts = {"btcy.eu", "www.btcy.eu"}
    authorization = "Basic " + base64.b64encode(f"{username}:{app_password}".encode("utf-8")).decode("ascii")
    opener = urllib.request.build_opener(
        SameSiteRedirect(allowed_hosts, authorization),
        urllib.request.HTTPSHandler(context=ssl.create_default_context()),
    )
    base = site + "/"

    with zipfile.ZipFile(zip_path) as archive:
        names = archive.namelist()
        require(bool(names) and all(name.startswith("wp-hogkit/") for name in names), "Unexpected package layout.")
        require(PLUGIN_FILE in names, "The package does not contain the WP HogKit entry point.")
        source = archive.read(PLUGIN_FILE).decode("utf-8", "replace")
        require(re.search(r"^ \* Version: 0\.0\.5$", source, re.MULTILINE) is not None, "Package version is not 0.0.5.")
    print("Package validation: PASS", flush=True)

    user_url = urllib.parse.urljoin(base, "wp-json/wp/v2/users/me?context=edit&_fields=id,capabilities")
    user = json_request(opener, authorization, user_url)
    require(isinstance(user, dict) and isinstance(user.get("id"), int), "WordPress did not authenticate the configured user.")
    capabilities = user.get("capabilities")
    require(isinstance(capabilities, dict), "WordPress did not report user capabilities.")
    for capability in ("install_plugins", "activate_plugins"):
        require(capabilities.get(capability) is True, f"WordPress user lacks {capability}.")
    print("WordPress REST authentication and deployment capabilities: PASS", flush=True)

    plugins_url = urllib.parse.urljoin(base, "wp-json/wp/v2/plugins?context=view&_fields=plugin,status,version,name")
    plugins = json_request(opener, authorization, plugins_url)
    require(isinstance(plugins, list), "WordPress returned an unexpected plugin inventory.")
    existing = next((item for item in plugins if item.get("plugin") == PLUGIN_FILE), None)
    if existing is not None:
        require("hogkit" in str(existing.get("name", "")).lower(), "A different plugin occupies the WP HogKit path.")
        if version_tuple(existing.get("version")) > version_tuple(EXPECTED_VERSION):
            raise DeployFailure("A newer WP HogKit version is already installed; no downgrade was attempted.")
    print("Plugin inventory: PASS", flush=True)

    ftp_host = os.environ.get("FTP_HOST", "").strip()
    ftp_username = os.environ.get("FTP_USERNAME", "")
    ftp_password = os.environ.get("FTP_PASSWORD", "")
    ftp_remote_path = os.environ.get("FTP_REMOTE_PATH", "").strip()
    require(
        all((ftp_host, ftp_username, ftp_password, ftp_remote_path)),
        "btcy.eu returns HTTP 403 for WordPress ZIP uploads. Configure FTPS secrets FTP_HOST, FTP_USERNAME, FTP_PASSWORD and variable FTP_REMOTE_PATH.",
    )
    upload_via_ftps(
        zip_path,
        ftp_host,
        ftp_username,
        ftp_password,
        ftp_remote_path,
        os.environ.get("FTP_PORT", "21"),
    )


    plugins = json_request(opener, authorization, plugins_url)
    installed = next((item for item in plugins if item.get("plugin") == PLUGIN_FILE), None)
    require(installed is not None, "WordPress does not report WP HogKit as installed after the upload.")
    require(installed.get("version") == EXPECTED_VERSION, "WordPress did not report the expected 0.0.5 version.")
    print("Installed WP HogKit version: 0.0.5", flush=True)

    plugin_endpoint = urllib.parse.urljoin(
        base,
        "wp-json/wp/v2/plugins/" + urllib.parse.quote(PLUGIN_FILE, safe=""),
    )
    activation_body = urllib.parse.urlencode({"status": "active"}).encode("ascii")
    activation_status, _, activation_type, activation_response = perform(
        opener,
        authorization,
        plugin_endpoint,
        method="POST",
        body=activation_body,
        headers={"Content-Type": "application/x-www-form-urlencoded"},
    )
    if activation_status != 200:
        raise DeployFailure(f"WordPress plugin activation returned HTTP {activation_status}.")
    if "json" in activation_type.lower():
        try:
            activation_json = json.loads(activation_response)
            require(
                isinstance(activation_json, dict) and activation_json.get("status") == "active",
                "WordPress did not confirm plugin activation.",
            )
        except (ValueError, UnicodeError):
            raise DeployFailure("WordPress returned an invalid activation response.")

    plugins = json_request(opener, authorization, plugins_url)
    installed = next((item for item in plugins if item.get("plugin") == PLUGIN_FILE), None)
    require(installed is not None and installed.get("version") == EXPECTED_VERSION, "Post-activation verification failed.")
    require(installed.get("status") == "active", "WordPress reports WP HogKit as inactive.")
    print("WP HogKit 0.0.5 activation: PASS", flush=True)


try:
    main()
except DeployFailure as error:
    print("DEPLOYMENT FAILED: " + str(error), flush=True)
    sys.exit(1)
except Exception:
    print("DEPLOYMENT FAILED: unexpected error; details withheld to protect credentials.", flush=True)
    sys.exit(1)
