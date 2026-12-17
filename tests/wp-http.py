"""Isolated real WordPress HTTP verification, no production data."""
import urllib.request
import urllib.parse
import urllib.error
import http.cookiejar
import html
import json
import re
import sys

base = sys.argv[1].rstrip("/")
opener = None
jar = None

def request(path, data=None):
    if data is not None:
        data = urllib.parse.urlencode(data).encode()
    return opener.open(urllib.request.Request(base + path, data=data), timeout=15).read().decode("utf-8", errors="replace")

def login(user, password):
    global opener, jar
    jar = http.cookiejar.CookieJar()
    opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
    request("/wp-login.php")
    request("/wp-login.php", {"log":user, "pwd":password, "wp-submit":"Log In", "redirect_to":base+"/wp-admin/", "testcookie":"1"})
    assert any(cookie.name.startswith("wordpress_logged_in_") for cookie in jar), "Fixture login failed"

def config_of(body):
    match = re.search(r'id="wphogkit-root"[^>]+data-config="([^"]+)"', body)
    assert match, "No authenticated HogKit shell"
    return json.loads(html.unescape(match.group(1)))

def expect_error(path, data, code):
    try:
        request(path, data)
    except urllib.error.HTTPError as error:
        assert error.code == code, f"Expected {code}, got {error.code}"
    else:
        raise AssertionError(f"Expected HTTP {code}")

opener = urllib.request.build_opener()
front = request("/")
assert "assets/admin/admin.js" not in front and "wphogkit-root" not in front, "Admin assets in frontend"

# Admin first visits the HogKit screen; legacy schema should be migrated there.
login("hogkit-admin", "hogkit-test-only-2026")
url = "/wp-admin/admin.php?page=wp-hogkit&view=settings"
ordinary = request("/wp-admin/index.php")
assert "assets/admin/admin.js" not in ordinary
settings = request(url)
config = config_of(settings)
assert config["contract"] == 1 and config["view"] == "settings" and config["appearance"] == "dark"
assert config["storage"]["cache_bytes"] == 3000000, "Legacy configured quota was reset"
assert len(config["products"]) == 4 and len(config["productGroups"]) == 3 and config["enabledCount"] == 0
assert {product["id"] for product in config["products"]} == {"web-analytics", "heatmaps", "session-replay", "surveys"}
assert all(product["intent"] == "disabled" and product["collection"] == "off" and product["adminRuntime"] == "inactive" for product in config["products"])
assert sum(product["implementation"] == "installed" for product in config["products"]) == 1
assert next(product for product in config["products"] if product["id"] == "web-analytics")["implementation"] == "installed"
assert "assets/admin/admin.js" in settings
assert "storage" not in config_of(request("/wp-admin/admin.php?page=wp-hogkit&view=overview"))
action = "/wp-admin/admin-post.php"
assert config["connection"]["state"] == "unconfigured" and config["connectionAction"]["secure"] is False
connection_payload = {"action":"wphogkit_connection", "operation":"connect", "_wpnonce":config["connectionAction"]["nonce"], "region":"eu","project_id":"12345","api_key":"phx_fixture_key_not_real_0123456789"}
expect_error(action, {**connection_payload,"_wpnonce":"invalid"},403)
expect_error(action + "?action=wphogkit_connection", None,405)
expect_error(action + "?_wpnonce=" + urllib.parse.quote(connection_payload["_wpnonce"]), {k:v for k,v in connection_payload.items() if k != "_wpnonce"},403)
expect_error(action,connection_payload,400) # local HTTP cannot accept API keys
expect_error(action,{**connection_payload,"operation":"unknown"},400)
tested = config_of(request(action, {"action":"wphogkit_connection","operation":"test","_wpnonce":connection_payload["_wpnonce"]}))
assert tested["connectionNotice"] == "missing" and tested["connection"]["state"] == "unconfigured"
removed = config_of(request(action, {"action":"wphogkit_connection","operation":"disconnect","_wpnonce":connection_payload["_wpnonce"]}))
assert removed["connectionNotice"] == "removed"
assert "connectionNotice" in config and config_of(request(url + "&connection_result=saved"))["connectionNotice"] is None
print("PASS: real connection controller rejects GET, invalid/body-missing nonce, invalid operation and insecure secret submission; safe signed feedback.")

nonce = config["appearanceAction"]["nonce"]
payload = {"action":"wphogkit_save_appearance", "appearance":"light", "return_view":"settings", "_wpnonce":nonce}
expect_error(action, {**payload, "_wpnonce":"invalid"}, 403)
expect_error(action + "?" + urllib.parse.urlencode(payload), None, 405)
expect_error(action + "?_wpnonce=" + urllib.parse.quote(nonce), {k:v for k,v in payload.items() if k != "_wpnonce"}, 403)
expect_error(action, {**payload, "appearance":"light!"}, 400)
updated = config_of(request(action, payload))
assert updated["appearance"] == "light" and updated["storage"]["cache_bytes"] == 3000000
print("PASS: real authorized migration, screen-scoped assets, settings preservation, POST-only action, body nonce, exact enum validation.")

# A dashboard viewer has no settings/diagnostics access, and does not receive
# the restricted payload even when requesting those views explicitly.
login("hogkit-viewer", "viewer-test-only-2026")
viewer = config_of(request(url))
assert viewer["view"] == "overview" and "storage" not in viewer and "connection" not in viewer and "connectionAction" not in viewer
assert "settings" not in viewer["links"] and "diagnostics" not in viewer["links"]
assert viewer["appearance"] == "auto"
viewer_nonce = viewer["appearanceAction"]["nonce"]
updated = config_of(request(action, {"action":"wphogkit_save_appearance","appearance":"dark","return_view":"settings","_wpnonce":viewer_nonce}))
assert updated["appearance"] == "dark" and updated["view"] == "overview" and "storage" not in updated
print("PASS: permission-scoped config, own-user preferences, and unauthorized return view fallback.")

login("hogkit-editor", "editor-test-only-2026")
try:
    denied = request(url)
    assert 'id="wphogkit-root"' not in denied, "Unauthorized role received dashboard"
except urllib.error.HTTPError as error:
    assert error.code in (403, 401)
editor_nonce = json.loads(request(action + "?action=hogkit_ci_appearance_nonce"))["nonce"]
assert editor_nonce
expect_error(action, {"action":"wphogkit_save_appearance","appearance":"dark","return_view":"overview","_wpnonce":editor_nonce}, 403)
print("PASS: editor denied even with an independently valid nonce.")

editor_connection_nonce = json.loads(request(action + "?action=hogkit_ci_connection_nonce"))["nonce"]
expect_error(action, {"action":"wphogkit_connection","operation":"test","_wpnonce":editor_connection_nonce},403)
print("PASS: editor denied connection action even with an independently valid nonce.")
