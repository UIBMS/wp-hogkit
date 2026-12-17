#!/usr/bin/env python3
"""Serialize pinned PostHog web countryVectors into the WordPress map asset.

Supply countryVectors.tsx and country.ts from the commit recorded in
assets/admin/posthog-map-license.json. No projection or shape changes.
"""
import argparse
import json
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("vectors", type=Path)
parser.add_argument("names", type=Path)
args = parser.parse_args()
vectors = args.vectors.read_text(encoding="utf-8")
country_names = args.names.read_text(encoding="utf-8").split("export const COUNTRY_CODE_TO_LONG_NAME", 1)[1].split("\n}", 1)[0]
names = {m[0]: m[2] for m in re.findall(r"^\s+([A-Z]{2}): (['\"])(.*?)\2,", country_names, re.M)}
countries = []
for code, block in re.findall(r"^ {4}([A-Z]{2}): \(\n([\s\S]*?)^ {4}\),", vectors, re.M):
    paths = []
    for path in re.findall(r"<path\b([\s\S]*?)/>", block):
        attrs = dict(re.findall(r'(\w+)="([^"]*)"', path))
        item = {"d": attrs["d"], "className": attrs.get("className", "landxx")}
        if attrs.get("fill"):
            item["fill"] = attrs["fill"]
        paths.append(item)
    countries.append({"id": code, "name": names[code], "paths": paths})
assert len(countries) == 240 and sum(len(c["paths"]) for c in countries) == 2064
output = ROOT / "assets/admin/world-countries.json"
output.write_text(json.dumps(countries, ensure_ascii=False, separators=(",", ":")) + "\n", encoding="utf-8")
