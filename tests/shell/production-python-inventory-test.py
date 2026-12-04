"""Offline regression tests for the production Python distribution inventory."""

import importlib.util
import json
import unittest
from pathlib import Path
from types import SimpleNamespace

spec = importlib.util.spec_from_file_location(
    "inventory", Path(__file__).with_name("production-python-inventory.py")
)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


def distribution(name, version="1.2.3", direct=None):
    return SimpleNamespace(
        metadata={"Name": name}, version=version,
        read_text=lambda filename: None if direct is None else json.dumps(direct),
    )


class InventoryTest(unittest.TestCase):
    def test_pinned_packages_are_sorted(self):
        self.assertEqual(["alpha==1.2.3", "zulu==1.2.3"],
                         module.inventory([distribution("Zulu"), distribution("alpha")]))

    def test_distribution_names_are_canonicalized(self):
        self.assertEqual(
            ["curl-cffi==0.17.0", "pint==0.26.2", "pydantic-core==2.50.5",
             "typing-extensions==4.16.0"],
            module.inventory([
                distribution("Pint", "0.26.2"),
                distribution("pydantic_core", "2.50.5"),
                distribution("typing.Extensions", "4.16.0"),
                distribution("curl_cffi", "0.17.0"),
            ]),
        )

    def test_local_directory_origin_is_preserved(self):
        self.assertEqual(
            ["gpxtrackposter @ file:///var/www/html/vendor/runalyze/gpxtrackposter"],
            module.inventory([distribution("gpxtrackposter", direct={
                "url": "file:///var/www/html/vendor/runalyze/gpxtrackposter", "dir_info": {}
            })]),
        )

    def test_duplicate_normalized_names_are_rejected(self):
        with self.assertRaises(ValueError):
            module.inventory([distribution("a_b"), distribution("A-B")])

    def test_pip_is_rejected(self):
        with self.assertRaises(ValueError):
            module.inventory([distribution("pip")])

    def test_empty_inventory_is_rejected(self):
        with self.assertRaises(ValueError):
            module.inventory([])

    def test_editable_and_non_directory_sources_are_rejected(self):
        for source in (
            {"url": "file:///source", "dir_info": {"editable": True}},
            {"url": "https://example.invalid/package.whl", "archive_info": {}},
        ):
            with self.subTest(source=source), self.assertRaises(ValueError):
                module.inventory([distribution("fixture", direct=source)])


if __name__ == "__main__":
    unittest.main()
