#!/usr/bin/env python3
"""Upload the allowlisted WP HogKit ZIP through WordPress admin, then activate it."""
import base64
import html
import http.cookiejar
import json
import os
import re
import ssl
import sys
import urllib.error
import urllib.parse
import urllib.request
import zipfile
from html.parser import HTMLParser
from pathlib import Path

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


class UploadFormParser(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.forms = []
        self.current = None

    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        if tag == "form" and self.current is None:
            action = values.get("action", "")
            if values.get("id") == "plugin-upload" or "upload-plugin" in action:
                self.current = {"action": action, "fields": {}, "has_plugin_file": False}
            return

        if self.current is None or tag != "input":
            return

        name = values.get("name")
        if not name:
            return

        field_type = (values.get("type") or "text").lower()
        if field_type == "file":
            if name == "pluginzip":
                self.current["has_plugin_file"] = True
        elif field_type in {"hidden", "submit"}:
            self.current["fields"][name] = values.get("value", "")

    def handle_startendtag(self, tag, attrs):
        self.handle_starttag(tag, attrs)
        self.handle_endtag(tag)

    def handle_endtag(self, tag):
        if tag == "form" and self.current is not None:
            self.forms.append(self.current)
            self.current = None


class WordPressLoginFormParser(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.fields = None
        self.action = ""
        self._active = False

    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        if tag == "form" and values.get("id") == "loginform":
            self._active = True
            self.action = values.get("action", "")
            self.fields = {}
        elif self._active and tag == "input":
            name = values.get("name")
            field_type = (values.get("type") or "text").lower()
            if name and field_type in {"hidden", "submit"}:
                self.fields[name] = values.get("value", "")

    def handle_endtag(self, tag):
        if tag == "form" and self._active:
            self._active = False


class OverwriteLinkParser(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.links = []

    def handle_starttag(self, tag, attrs):
        if tag != "a":
            return
        href = dict(attrs).get("href", "")
        if "action=upload-plugin" in href and "overwrite=update-plugin" in href:
            self.links.append(href)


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


def multipart(fields, zip_path):
    boundary = "----WPHogKit" + base64.urlsafe_b64encode(os.urandom(18)).decode("ascii").rstrip("=")
    chunks = []
    for name, value in fields.items():
        safe_name = re.sub(r"[^A-Za-z0-9_.-]", "", name)
        chunks.append(
            f"--{boundary}\r\n"
            f'Content-Disposition: form-data; name="{safe_name}"\r\n\r\n'
            f"{value}\r\n".encode("utf-8")
        )

    chunks.append(
        f"--{boundary}\r\n"
        'Content-Disposition: form-data; name="pluginzip"; filename="wp-hogkit-0.0.5.zip"\r\n'
        "Content-Type: application/zip\r\n\r\n".encode("utf-8")
    )
    chunks.append(zip_path.read_bytes())
    chunks.append(f"\r\n--{boundary}--\r\n".encode("ascii"))
    return boundary, b"".join(chunks)





class SafePageSummary(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.capture = None
        self.ignored = 0
        self.title = ""
        self.heading = ""
        self.text_parts = []

    def handle_starttag(self, tag, attrs):
        if tag in {"script", "style"}:
            self.ignored += 1
        elif tag == "title":
            self.capture = "title"
        elif tag in {"h1", "h2"}:
            self.capture = "heading"

    def handle_endtag(self, tag):
        if tag in {"script", "style"} and self.ignored:
            self.ignored -= 1
        elif tag == "title" and self.capture == "title":
            self.capture = None
        elif tag in {"h1", "h2"} and self.capture == "heading":
            self.capture = None

    def handle_data(self, data):
        if self.ignored:
            return
        value = " ".join(data.split())
        if not value:
            return
        self.text_parts.append(value)
        if self.capture == "title" and not self.title:
            self.title = value[:100]
        elif self.capture == "heading" and not self.heading:
            self.heading = value[:100]


def classify_upload_rejection(body, content_type, result_url):
    text = body.decode("utf-8", "replace").lower()
    categories = (
        (("nonce", "link has expired", "are you sure you want to do this"), "WordPress rejected the upload nonce"),
        (("not allowed to install plugins", "not allowed to access this page", "insufficient permissions", "do not have permission"), "WordPress rejected the admin capability check"),
        (("wordfence", "sucuri", "mod_security", "modsecurity", "cloudflare", "access denied", "request blocked", "firewall"), "A security filter rejected the upload request"),
        (("413 request entity", "request entity too large", "file is too large"), "The server rejected the uploaded file size"),
    )
    for phrases, description in categories:
        if any(phrase in text for phrase in phrases):
            return description
    summary = SafePageSummary()
    summary.feed(body.decode("utf-8", "replace"))
    detail = summary.heading or summary.title or "no page title"
    plain_text = " ".join(summary.text_parts).lower()
    if "forbidden" in plain_text or "permission to access" in plain_text:
        return "The web server returned a 403 Forbidden page for the plugin upload endpoint"
    if "security" in plain_text or "firewall" in plain_text or "request blocked" in plain_text:
        return "A hosting security rule rejected the plugin upload request"
    if "not allowed" in plain_text or "insufficient permission" in plain_text:
        return "WordPress rejected the admin permission for plugin upload"
    indicators = (
        "403", "forbidden", "permission", "denied", "access", "security",
        "blocked", "firewall", "request", "resource", "server", "wordpress",
        "error", "nonce", "upload",
    )
    present = [word for word in indicators if word in plain_text]
    path = urllib.parse.urlsplit(result_url).path[:160]
    return (
        f"Unclassified rejection ({content_type or 'unknown content type'}, "
        f"{len(body)} response bytes, {detail[:100]}, indicators "
        f"{','.join(present) or 'none'}, path {path or '/'})"
    )


def version_tuple(value):
    try:
        return tuple(int(part) for part in value.split("."))
    except (AttributeError, ValueError):
        return (0,)



def establish_admin_session(opener, authorization, base, username, password, cookie_jar):
    login_url = urllib.parse.urljoin(base, "wp-login.php")
    status, page_url, _, page = perform(opener, authorization, login_url)
    require(status == 200, f"WordPress login page returned HTTP {status}.")
    page_text = page.decode("utf-8", "replace")
    login_form = WordPressLoginFormParser()
    login_form.feed(page_text)
    require(login_form.fields is not None, "WordPress did not provide its standard login form.")
    fields = dict(login_form.fields)
    fields["log"] = username
    fields["pwd"] = password
    fields.setdefault("wp-submit", "Log In")
    fields.setdefault("redirect_to", urllib.parse.urljoin(base, "wp-admin/"))
    fields.setdefault("testcookie", "1")
    body = urllib.parse.urlencode(fields).encode("utf-8")
    action_url = urllib.parse.urljoin(page_url, login_form.action or "wp-login.php")
    status, result_url, _, _ = perform(
        opener,
        authorization,
        action_url,
        method="POST",
        body=body,
        headers={
            "Content-Type": "application/x-www-form-urlencoded",
            "Referer": page_url,
        },
    )
    require(status == 200, f"WordPress login returned HTTP {status}.")
    require("wp-login.php" not in result_url, "WordPress rejected the configured admin login.")
    require(
        any(cookie.name.startswith("wordpress_logged_in_") for cookie in cookie_jar),
        "WordPress did not establish an admin session.",
    )
    print("WordPress admin session: PASS", flush=True)

def main():
    site = os.environ.get("WP_SITE_URL", "").strip().rstrip("/")
    username = os.environ.get("WP_USERNAME", "")
    app_password = os.environ.get("WP_APPLICATION_PASSWORD", "")
    admin_password = os.environ.get("WP_ADMIN_PASSWORD", "")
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
    cookie_jar = http.cookiejar.CookieJar()
    opener = urllib.request.build_opener(
        SameSiteRedirect(allowed_hosts, authorization),
        urllib.request.HTTPCookieProcessor(cookie_jar),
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

    require(
        bool(admin_password),
        "Add the ordinary WordPress login as the WP_ADMIN_PASSWORD secret in the development environment; application passwords authorize REST requests only.",
    )
    admin_opener = urllib.request.build_opener(
        SameSiteRedirect(allowed_hosts, ""),
        urllib.request.HTTPCookieProcessor(cookie_jar),
        urllib.request.HTTPSHandler(context=ssl.create_default_context()),
    )
    establish_admin_session(admin_opener, "", base, username, admin_password, cookie_jar)

    upload_page_url = urllib.parse.urljoin(base, "wp-admin/plugin-install.php?tab=upload")
    status, final_url, content_type, page = perform(admin_opener, "", upload_page_url)
    require(status == 200, f"WordPress plugin upload screen returned HTTP {status}.")
    require("wp-login.php" not in final_url, "WordPress did not accept the application password for the upload screen.")
    page_text = page.decode("utf-8", "replace")
    require('id="loginform"' not in page_text and "name=\"log\"" not in page_text, "WordPress returned a login page.")
    form_parser = UploadFormParser()
    form_parser.feed(page_text)
    form = next((item for item in form_parser.forms if item["has_plugin_file"]), None)
    require(form is not None, "WordPress did not expose its plugin ZIP upload form.")
    require(form["fields"].get("_wpnonce"), "WordPress upload form did not provide a security nonce.")
    upload_url = urllib.parse.urljoin(final_url, form["action"] or "update.php?action=upload-plugin")
    upload_boundary, upload_body = multipart(form["fields"], zip_path)
    origin = f"{parsed_site.scheme}://{parsed_site.netloc}"
    status, result_url, upload_content_type, result_body = perform(
        admin_opener,
        "",
        upload_url,
        method="POST",
        body=upload_body,
        headers={
            "Content-Type": f"multipart/form-data; boundary={upload_boundary}",
            "Referer": final_url,
            "Origin": origin,
        },
    )
    require(
        status == 200,
        f"WordPress ZIP upload returned HTTP {status}: {classify_upload_rejection(result_body, upload_content_type, result_url)}.",
    )
    require("wp-login.php" not in result_url, "WordPress ended the upload at a login page.")

    result_text = result_body.decode("utf-8", "replace")
    overwrite_parser = OverwriteLinkParser()
    overwrite_parser.feed(result_text)
    if overwrite_parser.links:
        require(existing is not None, "WordPress requested an overwrite but HogKit was not installed before upload.")
        require(version_tuple(existing.get("version")) <= version_tuple(EXPECTED_VERSION), "Refusing an unsafe plugin overwrite.")
        overwrite_url = urllib.parse.urljoin(result_url, html.unescape(overwrite_parser.links[0]))
        overwrite_status, overwrite_final_url, _, _ = perform(admin_opener, "", overwrite_url)
        require(overwrite_status == 200 and "wp-login.php" not in overwrite_final_url, "WordPress could not complete the HogKit update.")
    print("WordPress plugin ZIP upload: submitted", flush=True)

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
