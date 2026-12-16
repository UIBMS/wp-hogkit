#!/usr/bin/env python3
"""Build a deterministic, explicitly allowlisted WordPress development ZIP."""
from pathlib import Path
import argparse
import hashlib
import re
import zipfile

ROOT = Path(__file__).resolve().parents[1]
# Include only runtime source/assets and required distribution documents.
FILES = ("wp-hogkit.php", "uninstall.php", "readme.txt", "LICENSE")
DIRS = ("src", "assets/admin", "languages")

def current_version() -> str:
    return re.search(r"^ \* Version: ([0-9.]+)$", (ROOT / "wp-hogkit.php").read_text(), re.M).group(1)


def package(output: Path) -> str:
    version = current_version()
    if output.name != f"wp-hogkit-{version}.zip":
        raise ValueError(f"Expected wp-hogkit-{version}.zip")
    paths = [ROOT / f for f in FILES]
    for folder in DIRS:
        paths.extend(p for p in (ROOT / folder).rglob("*") if p.is_file() and p.suffix in {".php", ".js", ".css", ".json", ".mo", ".po", ".pot"})
    output.parent.mkdir(parents=True, exist_ok=True)
    with zipfile.ZipFile(output, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
        for path in sorted(paths, key=lambda p: p.relative_to(ROOT).as_posix()):
            if path.is_symlink() or not path.is_file():
                raise ValueError("Unexpected package input: " + str(path))
            name = "wp-hogkit/" + path.relative_to(ROOT).as_posix()
            info = zipfile.ZipInfo(name, date_time=(2026, 12, 16, 0, 0, 0))
            info.create_system = 3
            info.external_attr = (0o100644 << 16)
            info.compress_type = zipfile.ZIP_DEFLATED
            archive.writestr(info, path.read_bytes(), compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
    with zipfile.ZipFile(output) as archive:
        if archive.testzip() is not None or not all(n.startswith("wp-hogkit/") for n in archive.namelist()):
            raise ValueError("Invalid archive")
    return hashlib.sha256(output.read_bytes()).hexdigest()

if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--output", type=Path, default=ROOT / f"dist/wp-hogkit-{current_version()}.zip")
    args = parser.parse_args()
    print(package(args.output), args.output)
