#!/usr/bin/env python3
"""Split the Pandoc HTML book into PY4E-style chapter pages with a dropdown."""

from __future__ import annotations

import html
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent
DIST = ROOT / "dist"
CHAPTER_DIR = ROOT / "chapters"

CHAPTER_FILES = [
    "00-preface.md",
    "01-two-kinds-of-courses.md",
    "02-getting-started.md",
    "03-around-the-course.md",
    "04-home.md",
    "05-navigation.md",
    "06-lessons.md",
    "07-pages.md",
    "08-files.md",
    "09-quizzes.md",
    "10-discussions-announcements.md",
    "11-assignments-calendar-grades.md",
    "12-roster-invite-catalog.md",
    "13-settings.md",
    "14-import-export-copy.md",
    "15-student-view.md",
    "16-plus.md",
    "17-first-week.md",
    "18-glossary.md",
]


def chapter_label(md_name: str, heading: str) -> str:
    stem = Path(md_name).stem
    number = stem.split("-", 1)[0]
    if number == "00":
        return heading
    if number == "18":
        return heading
    return f"Chapter {int(number)}: {heading}"


def first_heading(md_path: Path) -> str:
    for line in md_path.read_text().splitlines():
        if line.startswith("# "):
            title = line[2:].strip()
            title = re.sub(r"\s*\{[^}]*\}\s*$", "", title)
            return title
    raise SystemExit(f"No heading in {md_path}")


def dropdown(chapters: list[dict], selected: str, select_id: str) -> str:
    options = ['  <option value="index.html"' + (' selected' if selected == "index.html" else "") + ">Contents</option>"]
    for chapter in chapters:
        sel = " selected" if chapter["html"] == selected else ""
        options.append(
            f'  <option value="{html.escape(chapter["html"])}"{sel}>'
            f'{html.escape(chapter["label"])}</option>'
        )
    handler = "onChapterSelect(this)"
    return (
        f'<div class="chapter-jump">\n'
        f'<select id="{select_id}" onchange="{handler}" aria-label="Jump to chapter">\n'
        + "\n".join(options)
        + "\n</select>\n</div>"
    )


def page(title: str, body: str) -> str:
    return f"""<!DOCTYPE html>
<html lang="en-US">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>{html.escape(title)}</title>
  <link rel="stylesheet" href="book.css" />
  <script>
  function onChapterSelect(sel) {{
    if (sel && sel.value) window.location = sel.value;
  }}
  </script>
</head>
<body>
<main class="book-page">
<p class="book-home"><a href="index.html">Teaching with Tsugi</a></p>
{body}
</main>
</body>
</html>
"""


def main() -> None:
    source = DIST / "all.html"
    if not source.exists():
        raise SystemExit("manual/dist/all.html is missing; run the Pandoc HTML build first.")

    full = source.read_text()
    nav_end = full.find("</nav>")
    if nav_end < 0:
        raise SystemExit("Could not find the table of contents in all.html")
    toc_start = full.find('<nav id="TOC"')
    toc_html = full[toc_start : nav_end + len("</nav>")]
    header_start = full.find('<header id="title-block-header">')
    header_html = full[header_start : full.find("</header>") + len("</header>")]

    rest = full[nav_end + len("</nav>") :]
    rest = rest[: rest.rfind("</body>")]
    chunks = [chunk.strip() for chunk in re.split(r"(?=<h1 )", rest) if chunk.strip()]
    if len(chunks) != len(CHAPTER_FILES):
        raise SystemExit(
            f"Expected {len(CHAPTER_FILES)} chapter chunks, found {len(chunks)}"
        )

    chapters = []
    id_to_file: dict[str, str] = {}
    for md_name, chunk in zip(CHAPTER_FILES, chunks):
        html_name = Path(md_name).with_suffix(".html").name
        heading = first_heading(CHAPTER_DIR / md_name)
        id_match = re.search(r'<h1[^>]*\sid="([^"]+)"', chunk)
        if not id_match:
            raise SystemExit(f"Chapter chunk for {md_name} has no id")
        chapter_id = id_match.group(1)
        chapters.append(
            {
                "md": md_name,
                "html": html_name,
                "heading": heading,
                "label": chapter_label(md_name, heading),
                "id": chapter_id,
                "chunk": chunk,
            }
        )
        id_to_file[chapter_id] = html_name

    # Subsection anchors belong to the chapter whose chunk contains them.
    for chapter in chapters:
        for anchor in re.findall(r'\sid="([^"]+)"', chapter["chunk"]):
            id_to_file.setdefault(anchor, f'{chapter["html"]}#{anchor}')

    def toc_href(match: re.Match[str]) -> str:
        anchor = match.group(1)
        target = id_to_file.get(anchor, f"#{anchor}")
        return f'href="{html.escape(target)}"'

    toc_html = re.sub(r'href="#([^"]+)"', toc_href, toc_html)

    index_body = "\n".join(
        [
            dropdown(chapters, "index.html", "chapters"),
            header_html,
            toc_html,
            dropdown(chapters, "index.html", "chapters_footer"),
        ]
    )
    (DIST / "index.html").write_text(page("Teaching with Tsugi", index_body))

    for chapter in chapters:
        body = "\n".join(
            [
                dropdown(chapters, chapter["html"], "chapters"),
                chapter["chunk"],
                dropdown(chapters, chapter["html"], "chapters_footer"),
            ]
        )
        title = f'{chapter["label"]} – Teaching with Tsugi'
        (DIST / chapter["html"]).write_text(page(title, body))

    print(f"Wrote contents and {len(chapters)} chapter pages in {DIST}")


if __name__ == "__main__":
    sys.exit(main())
