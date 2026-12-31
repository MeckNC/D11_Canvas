# Changelog

## 0.8.5 – Dec. 31, 2026

- "Convert to HTML" in the PDF Check list is gray while AI is stopped, like the button on the PDF’s own page.

## 0.8.4 – Dec. 31, 2026

- Scheduled AI work also waits while AI is stopped on all County sites from the parent site.

## 0.8.3 – Dec. 31, 2026

- While all AI is stopped, the AI buttons stay, grayed out, instead of going away.

## 0.8.2 – Dec. 28, 2026

- Pages read from a browser were answered with a redirect by the site's HTTPS rule, and that was taken for a page without links. They are read as secure now, and a redirect is never taken for the page.
- Pages with corrected links are not sent to the AI for translation again.

## 0.8.1 – Dec. 28, 2026

- "Fix and publish" and "Check now" read pages in the theme of the site. In the admin theme the content of Canvas pages is missing, so their links were not found.

## 0.8.0 – Dec. 28, 2026

- "Fix all wrong links": every wrong DAM link on one screen, fixed and published with one button, without opening the pages. Each right link is tested first. Only links change.
- A page with an unpublished draft keeps its draft, and the draft gets the right link too.
- The button on one PDF also publishes now, instead of making drafts.
- The list follows at once. The right link keeps the title, the web page and the review of the wrong one.

## 0.7.1 – Dec. 27, 2026

- A PDF that is linked from the middle of a sentence is listed by its file name, not by the words of the link.

## 0.7.0 – Dec. 27, 2026

- PDF Check is its own item in the admin sidebar, after AI Center.
- One list of every PDF on the site, with a search. Before, it showed one group at a time and left out PDFs that no page links to. It uses the County responsive table, so rows become cards on a phone.
- Grades from A to F, as at school, for the automatic checks of WCAG 2.2 AA. An A does not say that a PDF meets it. A person can mark a PDF as reviewed, with their name and the date. The mark goes away when the file changes.
- "Convert to HTML" on each row.
- Finds PDFs behind DAM share links (/s/…), which do not say that they are PDFs. They open a viewer page or a converted copy without tags. The list shows them as "Wrong DAM link," finds the right link (/content/ID/original/…) and puts it in unpublished drafts of the pages when a person says so. The grade and the web page come from the original PDF.
- /content/ID/pdf/ links are marked too: the DAM takes the tags and the language out of that copy.
- Documents that no page links to any more leave the list, unless they are in the files or the media.

## 0.6.1 – Dec. 27, 2026

- Scanned pages are read by the larger model of the same family (GPT-5.4 where the site uses GPT-5.4 mini), and the small one checks it. The small one corrected mistakes that are printed in an adopted ordinance: "polices" became "policies" and "A1171" became "A117.1." Its tokens count for 3.5 times as much in the budget.
- A mark inside a number counts when the two readings are compared.
- Code finds two more kinds of mistakes in the PDF: a colon with nothing after it, and words that stand there twice in a row. Each mistake is an item of its own in the notes.
- The heading check no longer reports a skipped level that the page does not have.

## 0.6.0 – Dec. 27, 2026

- AI proofreads the text of an ordinance or policy and lists places in the PDF itself that look wrong: a missing clause, a misspelled word, two dates that differ, a section that does not exist. Each has to quote the text, and code drops a quote that is not there. Nothing on the page is changed.
- When the AI service's limit for each minute is reached, the draft waits and goes on. Pages that were read are kept for a day, so a run that stops does not start over.
- Quotation marks in the notes show as quotation marks.

## 0.5.0 – Dec. 27, 2026

- Scanned pages are turned the right way up. AI reads each one twice, whole and larger in two halves. Code compares the readings word by word, and AI looks again where they differ. The notes list every place.
- The reader copies spelling mistakes as printed, because an ordinance is an official record. A signature becomes [Signature].
- Sentences that run on in the next scanned page are joined.
- Ordinances and policies keep their printed labels, such as (a), (1) and iii., in nested lists. Other sections cite them.
- "Sec. IV" and "Ordinance Book 50, Document 53" are understood. The notes say when a section number is skipped.
- In an ordinance or policy no word may differ from the PDF: when AI changes one, code marks up that part alone.

## 0.4.2 – Dec. 27, 2026

- Alt text: code writes words in fancy lettering in ordinary capitals.

## 0.4.1 – Dec. 27, 2026

- The second look at alt text only says what is wrong; the first AI writes it again. When they cannot agree, the notes say so.
- A logo is named as a logo. An address or phone number in it goes in the notes. Alt text in capitals is turned down.
- A heading that comes again in each of several documents goes inside them, so the On this page list has no repeats.

## 0.4.0 – Dec. 27, 2026

- Picture strips across the top or bottom of a page (letterhead, slogans, color bars) are left out. The notes say on which pages.
- Alt text describes only what is in the picture. AI looks a second time with the picture alone and corrects what came from the text around it.

## 0.3.0 – Dec. 27, 2026

- Page types: a PDF can become a normal page, an ordinance or a policy. The form guesses from the title and first page; a person can change it.
- Code splits an ordinance or policy into articles, sections and subsections by its own numbers and headings, and checks that no word is lost. The page gets a Contents list, a filter, links to each section and links between them.
- AI writes the summary line. Code reads the ordinance or policy number from the PDF. Both are in the list to check.
- Alt text writes fancy lettering in ordinary capitals. The note about pictures made of lines no longer counts repeats.

## 0.2.0 – Dec. 27, 2026

- Pictures in the PDF are in the draft, at their place in the text. A picture used on several pages comes once. They are stored with the page, not in the media library, and are deleted with it.
- Alt text rule: the PDF's own description when it is good; if not, AI writes one by the County prompt from the picture and the text around it, and code turns down poor ones. Decoration gets empty alt text. With no good answer the picture has none, and the checks report it.
- A chart or map also gets a description of its facts, in the list for the person.
- Logos, charts and maps drawn with lines, and pictures packed in ways that cannot be opened, are listed by page.

## 0.1.7 – Dec. 27, 2026

- AI is told which lines are printed larger or in bold, so real headings are found.
- Headings with the same words get the same level.
- A table with no header cells gets row headers when it is a label and a value; words set in columns become a list.
- AI gets another try when it adds or drops even one word.
- Capitals inside sentences and tables stay as they are.

## 0.1.6 – Dec. 27, 2026

- Every new draft goes through the County accessibility checks, and what they find is in its "Check these first" list.
- After the parts are ready, one more step sets the heading levels for the whole page and gives web links names. Code allows only names made of words from the address or the text near it, and never a skipped level.
- "Page 2 of 6" lines and the form numbers next to them are left out, and listed.
- Text in capitals gets normal capitals; address lines stay together.
- Totals below a table no longer add an empty column to it, and tables have no empty header cells.
- AI gets a third try before a part falls back to plain paragraphs.

## 0.1.5 – Dec. 27, 2026

- Fixed: a value in a table with empty cells could land in the wrong column, and the word check did not see it. Code now works out the columns from where the text is printed, AI gets the empty cells, and code checks that each value is in its column. When AI moves one twice, code makes the table.
- A mark such as "*Quarterly" that points to a footnote can no longer be dropped.

## 0.1.3 – Dec. 27, 2026

- PDF check: an empty list says when there are PDFs that no page links to.
- Fixed: one dropped connection to the AI service ended a draft and lost the finished parts. That part is now tried up to three more times.
- Fixed: drafts of longer PDFs ran past the AI module's 60-second limit. Parts are smaller.
- Fixed: the AI module's link filter took web and email addresses out of the answers, so those parts lost their headings and lists. AI no longer gets the addresses; code puts them back as links.
- Drafting says about how long it takes.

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
