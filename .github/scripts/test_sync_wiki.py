import tempfile
import unittest
from pathlib import Path

from sync_wiki import sync_wiki


REPOSITORY = 'https://github.com/owner/project'


class SyncWikiTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name) / 'repository'
        self.source = self.root / 'docs/wiki'
        self.source.mkdir(parents=True)
        self.wiki = Path(self.temp.name) / 'wiki'
        self.wiki.mkdir()
        (self.root / 'docs/installation.md').write_text('# Installation\n')
        (self.root / 'docs/logo.png').write_bytes(b'example')
        (self.source / 'Guide.md').write_text('# Guide\n')
        (self.source / 'Home.md').write_text(
            '# Home\n'
            '[Guide](Guide.md#configuration)\n'
            '[Install](../installation.md#setup)\n'
            '[Directory](.. "Documentation")\n'
            '![Logo](../logo.png)\n'
            '[External](https://example.org/help)\n'
            '[Section](#section)\n'
            '`[sample](Guide.md)`\n'
            '```markdown\n[sample](Guide.md)\n```\n'
        )

    def sync(self):
        sync_wiki(self.root, self.wiki, REPOSITORY, 'develop')

    def test_publishes_pages_and_rewrites_links_without_changing_source(self):
        source = (self.source / 'Home.md').read_bytes()
        self.sync()
        result = (self.wiki / 'Home.md').read_text()
        self.assertIn('[Guide](https://github.com/owner/project/wiki/Guide#configuration)', result)
        self.assertIn('[Install](https://github.com/owner/project/blob/develop/docs/installation.md#setup)', result)
        self.assertIn('[Directory](https://github.com/owner/project/tree/develop/docs "Documentation")', result)
        self.assertIn('![Logo](https://github.com/owner/project/blob/develop/docs/logo.png?raw=1)', result)
        self.assertIn('[External](https://example.org/help)', result)
        self.assertIn('[Section](#section)', result)
        self.assertIn('`[sample](Guide.md)`', result)
        self.assertIn('```markdown\n[sample](Guide.md)\n```', result)
        self.assertTrue((self.wiki / 'Guide.md').is_file())
        self.assertEqual(source, (self.source / 'Home.md').read_bytes())

    def test_repeat_sync_is_idempotent_and_removes_only_managed_pages(self):
        (self.wiki / 'Manual.md').write_text('Keep this page.')
        self.sync()
        before = {p.name: p.read_bytes() for p in self.wiki.iterdir()}
        self.sync()
        self.assertEqual(before, {p.name: p.read_bytes() for p in self.wiki.iterdir()})
        (self.source / 'Guide.md').unlink()
        (self.source / 'Home.md').write_text('# Home\n')
        self.sync()
        self.assertFalse((self.wiki / 'Guide.md').exists())
        self.assertEqual('Keep this page.', (self.wiki / 'Manual.md').read_text())

    def test_rejects_broken_links_before_changing_existing_wiki(self):
        (self.wiki / 'Home.md').write_text('Existing content')
        (self.source / 'Home.md').write_text('[Missing](Missing.md)')
        with self.assertRaises(ValueError):
            self.sync()
        self.assertEqual('Existing content', (self.wiki / 'Home.md').read_text())
        self.assertFalse((self.wiki / 'Guide.md').exists())

    def test_rejects_missing_home_before_removing_managed_pages(self):
        self.sync()
        (self.source / 'Home.md').unlink()
        with self.assertRaises(ValueError):
            self.sync()
        self.assertTrue((self.wiki / 'Home.md').exists())

if __name__ == '__main__':
    unittest.main()
