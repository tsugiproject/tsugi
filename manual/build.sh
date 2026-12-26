#!/usr/bin/env bash
# Build the instructor manual from markdown.
# Usage: bash manual/build.sh
set -euo pipefail

ROOT="$(cd "$(dirname "$0")" && pwd)"
DIST="$ROOT/dist"
CHAPTERS=(
  "$ROOT/chapters/00-preface.md"
  "$ROOT/chapters/01-two-kinds-of-courses.md"
  "$ROOT/chapters/02-getting-started.md"
  "$ROOT/chapters/03-around-the-course.md"
  "$ROOT/chapters/04-home.md"
  "$ROOT/chapters/05-navigation.md"
  "$ROOT/chapters/06-lessons.md"
  "$ROOT/chapters/07-pages.md"
  "$ROOT/chapters/08-files.md"
  "$ROOT/chapters/09-quizzes.md"
  "$ROOT/chapters/10-discussions-announcements.md"
  "$ROOT/chapters/11-assignments-calendar-grades.md"
  "$ROOT/chapters/12-roster-invite-catalog.md"
  "$ROOT/chapters/13-settings.md"
  "$ROOT/chapters/14-import-export-copy.md"
  "$ROOT/chapters/15-student-view.md"
  "$ROOT/chapters/16-plus.md"
  "$ROOT/chapters/17-first-week.md"
  "$ROOT/chapters/18-glossary.md"
)

if ! command -v pandoc >/dev/null 2>&1; then
  echo "pandoc is required. Install it, then run this script again." >&2
  exit 1
fi

mkdir -p "$DIST"

COMMON=(
  "$ROOT/metadata.yaml"
  "${CHAPTERS[@]}"
  --from markdown
  --toc
  --toc-depth=2
  --number-sections
  --standalone
)

echo "Building HTML..."
pandoc "${COMMON[@]}" \
  --to html5 \
  --css book.css \
  --output "$DIST/all.html"
cp "$ROOT/css/book.css" "$DIST/book.css"
python3 "$ROOT/build_html.py"

echo "Building EPUB..."
pandoc "${COMMON[@]}" \
  --to epub3 \
  --css "$ROOT/css/book.css" \
  --output "$DIST/teaching-with-tsugi.epub"

echo "Building PDF..."
PDF_OK=0
if command -v xelatex >/dev/null 2>&1; then
  if pandoc "${COMMON[@]}" \
    --to pdf \
    --pdf-engine=xelatex \
    --variable documentclass=book \
    --variable papersize=letter \
    --variable geometry:margin=1in \
    --variable fontsize=11pt \
    --variable mainfont="Palatino" \
    --variable colorlinks=true \
    --output "$DIST/teaching-with-tsugi.pdf"; then
    PDF_OK=1
  else
    echo "XeLaTeX PDF failed; trying a fallback." >&2
  fi
fi

if [[ "$PDF_OK" -eq 0 ]] && command -v wkhtmltopdf >/dev/null 2>&1; then
  wkhtmltopdf --enable-local-file-access \
    "$DIST/all.html" \
    "$DIST/teaching-with-tsugi.pdf"
  PDF_OK=1
fi

if [[ "$PDF_OK" -eq 0 ]]; then
  echo "Could not build a PDF. Install TeX (xelatex) or wkhtmltopdf." >&2
  exit 1
fi

echo "Building amazon.pdf..."
if ! command -v pdflatex >/dev/null 2>&1; then
  echo "pdflatex is required to build amazon.pdf." >&2
  exit 1
fi

AMAZON="$DIST/amazon-build"
rm -rf "$AMAZON"
mkdir -p "$AMAZON"
cp "$ROOT/createspace.sty" "$AMAZON/createspace.sty"
cp "$ROOT/template-amazon.latex" "$AMAZON/template-amazon.latex"

pandoc "$ROOT/chapters/00-preface.md" \
  --from markdown \
  --to latex \
  --top-level-division=chapter \
  --output "$AMAZON/preface.tex"

BODY_CHAPTERS=("${CHAPTERS[@]:1}")
pandoc "$ROOT/metadata.yaml" \
  "${BODY_CHAPTERS[@]}" \
  --from markdown \
  --to latex \
  --standalone \
  --toc \
  --toc-depth=2 \
  --number-sections \
  --top-level-division=chapter \
  --template="$AMAZON/template-amazon.latex" \
  --metadata toc-depth=2 \
  --variable fontsize=10pt \
  --variable documentclass=book \
  --output "$AMAZON/amazon.tex"

if ! grep -q 'input{preface.tex}' "$AMAZON/amazon.tex"; then
  echo "amazon.tex is missing the preface include." >&2
  exit 1
fi

(
  cd "$AMAZON"
  pdflatex -interaction=nonstopmode -halt-on-error amazon.tex
  pdflatex -interaction=nonstopmode -halt-on-error amazon.tex
)
cp "$AMAZON/amazon.pdf" "$DIST/amazon.pdf"

echo "Wrote:"
echo "  $DIST/index.html"
echo "  $DIST/all.html"
echo "  $DIST/teaching-with-tsugi.epub"
echo "  $DIST/teaching-with-tsugi.pdf"
echo "  $DIST/amazon.pdf"
