# Teaching with Tsugi

Instructor manual for courses you author in Tsugi. The source is Markdown. HTML, PDF, and EPUB are built from that source.

This layout is meant to grow. Chapters stay as separate files. The same Markdown can later take a cover, screenshots, an index, and a print interior for a bookstore or Amazon.

## Read

- HTML: [dist/index.html](dist/index.html) — contents page, then one page per chapter with a chapter dropdown
- PDF: [dist/teaching-with-tsugi.pdf](dist/teaching-with-tsugi.pdf)
- Amazon print interior: [dist/amazon.pdf](dist/amazon.pdf)
- EPUB: [dist/teaching-with-tsugi.epub](dist/teaching-with-tsugi.epub)

## Build

Needs [Pandoc](https://pandoc.org/). The reading PDF needs XeLaTeX or `wkhtmltopdf`. `amazon.pdf` needs `pdflatex`.

```bash
bash manual/build.sh
```

The script writes `manual/dist/`. Edit the chapter files, then rebuild. The built HTML, PDF, EPUB, and `amazon.pdf` are committed so the book can be read without Pandoc or TeX.

## Source

| Path | Role |
|------|------|
| `metadata.yaml` | Title, author, date |
| `chapters/` | One file per chapter |
| `css/book.css` | HTML and EPUB styles |
| `build.sh` | HTML, EPUB, reading PDF, and `amazon.pdf` |
| `build_html.py` | Splits the HTML book into chapter pages with a dropdown |
| `createspace.sty` | CreateSpace trim, bleed, and crop marks (CC BY-SA 3.0) |
| `template-amazon.latex` | Print interior template, same journal trim as PY4E |

## Amazon print interior

`amazon.pdf` follows `py4e/book3/amazon.pdf`:

- CreateSpace `journal` size with `trim` and `bleed`
- Finished trim 6.69 × 9.61 inches; PDF page 6.815 × 9.86 inches with bleed
- 0.75 inch gutter, 10 point type, crop marks
- Title, copyright, preface, contents, then the chapters

The cover is a separate file. KDP still wants a wrap cover sized to the final page count. A human copy edit still belongs before a public edition.
