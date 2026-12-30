"""Build the offline lookup index from the pinned, unmodified land polygons."""

import hashlib
import json
import sqlite3
import struct
import sys
import tempfile
import zipfile
from pathlib import Path

VERSION = "2026f"
SHA256 = "2d160501c844d382233f30b0cd0db2533fe17f93a118a3d38959fe73e3ac20c3"
BLOCK = 128


def features(archive):
    with archive.open("rb") as source:
        if hashlib.file_digest(source, "sha256").hexdigest() != SHA256:
            raise ValueError("Unexpected timezones.geojson.zip checksum")
    # Decode one feature at a time. This delimiter belongs to the pinned archive.
    with zipfile.ZipFile(archive) as dataset, dataset.open("combined.json") as stream:
        marker = b'{"type":"Feature",'
        pending = b""
        while chunk := stream.read(1024 * 1024):
            parts = (pending + chunk).split(marker)
            pending = parts.pop()
            for part in parts:
                if part.endswith(b","):
                    yield json.loads(marker + part[:-1])
        yield json.loads(marker + pending.rstrip()[:-2])


def encode(value):
    integer = round(value * 1_000_000)
    if integer / 1_000_000 != value:
        raise ValueError("Source precision exceeds six decimals")
    return integer + 180_000_000


def add_polygon(db, number, zone, rings):
    west = min(x for x, _ in rings[0])
    for ring in rings:
        if ring[0] != ring[-1]:
            raise ValueError("Unclosed ring")
        for start in range(0, len(ring) - 1, BLOCK):
            points = ring[start:start + BLOCK + 1]
            xs, ys = zip(*points)
            data = struct.pack("<" + "II" * len(points),
                               *(encode(v) for point in points for v in point))
            row = db.execute("INSERT INTO edges VALUES(NULL, ?, ?, ?)", (number, zone, data))
            # A ray to the east can cross this block even west of the block itself.
            db.execute("INSERT INTO bounds VALUES(?, ?, ?, ?, ?)",
                       (row.lastrowid, west, max(xs), min(ys), max(ys)))


def build(archive, target):
    with tempfile.TemporaryDirectory(dir=target.parent) as directory:
        path = Path(directory) / "index.sqlite"
        db = sqlite3.connect(path)
        try:
            db.executescript("""
                CREATE TABLE edges(id INTEGER PRIMARY KEY, polygon INTEGER, tzid TEXT, points BLOB);
                CREATE VIRTUAL TABLE bounds USING rtree(id, west, east, south, north);
                CREATE TABLE source(version TEXT, sha256 TEXT, credit TEXT, license TEXT);
            """)
            db.execute("INSERT INTO source VALUES(?, ?, ?, ?)", (
                VERSION, SHA256, "Timezone Boundary Builder, © OpenStreetMap contributors",
                "https://opendatacommons.org/licenses/odbl/1-0/"))
            polygon = 0
            for count, feature in enumerate(features(archive), 1):
                geometry = feature["geometry"]
                shapes = geometry["coordinates"]
                if geometry["type"] == "Polygon":
                    shapes = [shapes]
                elif geometry["type"] != "MultiPolygon":
                    raise ValueError("Unsupported geometry")
                for rings in shapes:
                    polygon += 1
                    add_polygon(db, polygon, feature["properties"]["tzid"], rings)
            if count != 419:
                raise ValueError("Incomplete feature collection")
            db.commit()
            print(count, "features,", polygon, "polygons")
        finally:
            db.close()
        path.replace(target)


if __name__ == "__main__":
    build(Path(sys.argv[1]), Path(sys.argv[2]))
