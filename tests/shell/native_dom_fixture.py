"""Shared native DOM helpers for the browser fixtures."""

from pathlib import Path

DOM_HELPERS = Path(__file__).with_name("native-dom-fixture.js").read_text(encoding="utf-8")
