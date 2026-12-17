#!/usr/bin/env python3
"""Convert the bundled Natural Earth TopoJSON to compact local SVG paths."""
from __future__ import annotations

import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / "assets/admin/world-countries-110m.topojson"
OUTPUT = ROOT / "assets/admin/world-countries.json"
WIDTH, HEIGHT = 960, 500


def point(point: list[float], transform: dict) -> tuple[float, float]:
    lon = point[0] * transform["scale"][0] + transform["translate"][0]
    lat = point[1] * transform["scale"][1] + transform["translate"][1]
    return (lon + 180) * WIDTH / 360, (90 - lat) * HEIGHT / 180


def decode_arcs(topology: dict) -> list[list[tuple[float, float]]]:
    transform = topology["transform"]
    decoded = []
    for arc in topology["arcs"]:
        x = y = 0
        points = []
        for dx, dy in arc:
            x += dx
            y += dy
            points.append(point((x, y), transform))
        decoded.append(points)
    return decoded


def ring_path(references: list[int], arcs: list[list[tuple[float, float]]]) -> str:
    coordinates = []
    for reference in references:
        arc = arcs[~reference] if reference < 0 else arcs[reference]
        if reference < 0:
            arc = list(reversed(arc))
        coordinates.extend(arc if not coordinates else arc[1:])
    if not coordinates:
        return ""
    commands = [f"M{coordinates[0][0]:.1f},{coordinates[0][1]:.1f}"]
    commands.extend(f"L{x:.1f},{y:.1f}" for x, y in coordinates[1:])
    return "".join(commands) + "Z"


def geometry_path(geometry: dict, arcs: list[list[tuple[float, float]]]) -> str:
    parts = []
    if geometry["type"] == "Polygon":
        polygons = [geometry["arcs"]]
    elif geometry["type"] == "MultiPolygon":
        polygons = geometry["arcs"]
    else:
        return ""
    for polygon in polygons:
        for ring in polygon:
            path = ring_path(ring, arcs)
            if path:
                parts.append(path)
    return "".join(parts)


def main() -> None:
    topology = json.loads(SOURCE.read_text(encoding="utf-8"))
    arcs = decode_arcs(topology)
    countries = []
    for geometry in topology["objects"]["countries"]["geometries"]:
        name = geometry.get("properties", {}).get("name")
        path = geometry_path(geometry, arcs)
        if name and path:
            countries.append({"id": geometry.get("id", name), "name": name, "path": path})
    OUTPUT.write_text(json.dumps(countries, ensure_ascii=False, separators=(",", ":")) + "\n", encoding="utf-8")
    print(f"Generated {len(countries)} country paths ({OUTPUT.stat().st_size} bytes)")


if __name__ == "__main__":
    main()
