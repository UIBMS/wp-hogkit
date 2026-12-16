"""Package allowlist/version/byte-level reproducibility checks."""
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import zipfile
import unittest

ROOT = Path(__file__).resolve().parents[1]
class PackageTest(unittest.TestCase):
    def test_package(self):
        main = ROOT / "wp-hogkit.php"
        version = re.search(r"^ \* Version: ([0-9.]+)$", main.read_text(), re.M).group(1)
        self.assertIn(f"Stable tag: {version}", (ROOT / "readme.txt").read_text())
        self.assertIn(f"define( \'WPHOGKIT_VERSION\', \'{version}\' )", main.read_text())
        self.assertIn(f'\"version\": \"{version}\"', (ROOT / "package.json").read_text())
        with tempfile.TemporaryDirectory() as tmp:
            a = Path(tmp) / "a" / f"wp-hogkit-{version}.zip"
            b = Path(tmp) / "b" / f"wp-hogkit-{version}.zip"
            for out in (a,b):
                subprocess.run([sys.executable, str(ROOT/"scripts/package.py"), "--output", str(out)], check=True)
            self.assertEqual(a.read_bytes(), b.read_bytes())
            with zipfile.ZipFile(a) as z:
                self.assertIsNone(z.testzip())
                names = z.namelist()
                self.assertEqual(len(names),len(set(names)))
                self.assertIn("wp-hogkit/wp-hogkit.php",names)
                self.assertIn("wp-hogkit/uninstall.php",names)
                self.assertIn("wp-hogkit/LICENSE",names)
                self.assertIn("wp-hogkit/assets/admin/admin.js",names)
                self.assertIn("wp-hogkit/src/Core/Module/ModuleManager.php",names)
                self.assertIn("wp-hogkit/src/Core/Module/Catalog.php",names)
                self.assertIn("wp-hogkit/src/Core/Connection/Connection.php",names)
                self.assertIn("wp-hogkit/src/Core/Connection/Vault.php",names)
                self.assertIn("wp-hogkit/src/Admin/ConnectionController.php",names)
                for name in names:
                    self.assertTrue(name.startswith("wp-hogkit/"))
                    self.assertFalse(any(x in name.split("/") for x in (".github","tests","docs","node_modules","vendor","scripts")))
                    self.assertEqual(z.read(name), (ROOT / name.split("/",1)[1]).read_bytes())
if __name__ == "__main__":
    unittest.main()
