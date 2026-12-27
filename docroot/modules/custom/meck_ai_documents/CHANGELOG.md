# Changelog

## 0.1.2 – Dec. 27, 2026

- Fixed: words were split or joined in PDFs that use built-in fonts (Helvetica, Times, Courier) without letter widths.
- A title such as "CombinedPrint_73686643" no longer counts as a real title.

## 0.1.1 – Dec. 27, 2026

- PDF check: a "Check now" button, the date of the last look, and a clear message when the site has no PDFs.
- `drush meck-ai:documents-samples`: made-up PDFs and a page that links to them, for testing. `--remove` deletes them. Refuses to run on Stage and live sites.

## 0.1.0 – Dec. 27, 2026

- First version of A16: finds the PDFs in the site's files, document media and page links, and checks them for what screen readers need. Uses no AI for this.
- Content > PDF check: the PDFs with problems, those on the most pages first, and the pages that link to each.
- "Draft a web page": an unpublished Canvas page with the PDF Alternative component. AI marks up the text; code compares every word and number with the PDF.
