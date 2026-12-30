#!/usr/bin/env python3
"""Render the repository's Markdown documentation for GitHub Wiki."""

import argparse
import re
from pathlib import Path
from urllib.parse import quote, unquote, urlsplit


MARKER = '<!-- Generated from docs/wiki/'
LINK = re.compile(r'(?P<prefix>!?\[[^\]\n]*\]\()(?P<target>[^\s)]+)(?P<suffix>(?:\s+"[^"]*")?\))')
FENCE = re.compile(r'^ {0,3}(`{3,}|~{3,})(.*)$')
INLINE_CODE = re.compile(r'(`+).*?\1')


def render_page(page, root, pages, repository, branch):
    def replace_link(match):
        target = urlsplit(match['target'])
        if target.scheme or target.netloc or not target.path or target.path.startswith('/'):
            return match[0]

        path = (page.parent / unquote(target.path)).resolve()
        if not path.is_relative_to(root) or not path.exists():
            raise ValueError(f'{page.relative_to(root)}: broken repository link {match["target"]}')

        image = match['prefix'].startswith('!')
        if path in pages and not image:
            url = f'{repository}/wiki/{quote(pages[path].stem.replace(" ", "-"))}'
        else:
            kind = 'tree' if path.is_dir() else 'blob'
            url = f'{repository}/{kind}/{quote(branch, safe="")}/{quote(path.relative_to(root).as_posix())}'
        query = target.query
        if image:
            query = f'{query}&raw=1' if query else 'raw=1'
        if query:
            url += f'?{query}'
        if target.fragment:
            url += f'#{target.fragment}'
        return match['prefix'] + url + match['suffix']

    lines = []
    fence = None
    for line in page.read_text(encoding='utf-8').splitlines(keepends=True):
        marker = FENCE.match(line)
        if fence:
            if marker and marker[1][0] == fence[0] and len(marker[1]) >= len(fence) and not marker[2].strip():
                fence = None
            lines.append(line)
        elif marker:
            fence = marker[1]
            lines.append(line)
        elif line.startswith(('    ', '\t')):
            lines.append(line)
        else:
            start = 0
            pieces = []
            for code in INLINE_CODE.finditer(line):
                pieces.extend((LINK.sub(replace_link, line[start:code.start()]), code[0]))
                start = code.end()
            pieces.append(LINK.sub(replace_link, line[start:]))
            lines.append(''.join(pieces))

    return f'<!-- Generated from {page.relative_to(root).as_posix()}. Edit the repository source. -->\n\n' + ''.join(lines)


def sync_wiki(root, wiki, repository, branch):
    root = root.resolve()
    source = root / 'docs/wiki'
    if not (source / 'Home.md').is_file():
        raise ValueError('docs/wiki/Home.md is missing')

    pages = {}
    names = set()
    for page in sorted(source.rglob('*.md')):
        name = page.stem.replace(' ', '-').casefold()
        if page.is_symlink() or name in names:
            raise ValueError(f'Unsupported or duplicate wiki page: {page.relative_to(root)}')
        names.add(name)
        pages[page.resolve()] = Path(page.name)

    # Render everything before writing, so broken links leave the wiki untouched.
    rendered = {name: render_page(page, root, pages, repository.rstrip('/'), branch) for page, name in pages.items()}
    wiki.mkdir(parents=True, exist_ok=True)
    for name in rendered:
        if (wiki / name).is_symlink():
            raise ValueError(f'Wiki page must not be a symbolic link: {name}')
    for name, content in rendered.items():
        (wiki / name).write_text(content, encoding='utf-8')
    for page in wiki.glob('*.md'):
        if Path(page.name) not in rendered and not page.is_symlink() and page.read_text(encoding='utf-8', errors='replace').startswith(MARKER):
            page.unlink()
    return len(rendered)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('wiki', type=Path)
    parser.add_argument('--repository-url', required=True)
    parser.add_argument('--branch', default='develop')
    args = parser.parse_args()
    print(f'Synchronized {sync_wiki(Path.cwd(), args.wiki, args.repository_url, args.branch)} wiki pages.')


if __name__ == '__main__':
    main()
