# Changelog — Folder Compare

All notable changes, newest first. Each entry records **what** changed, **why**, **how** it was implemented,
the **files** involved and how it was **verified**, so the implementation flow of every feature can be traced later.

Versioning: `MAJOR.MINOR.PATCH` — MAJOR for breaking changes (data/config format), MINOR for new features,
PATCH for fixes. The installer version is set with `installer\build.ps1 -Version`.

---

## How to record a change

Add an entry under **[Unreleased]** while working; when building a release, rename it to the version and date.

```markdown
### <Short feature / fix name>
- **Type:** Added | Changed | Fixed | Removed | Security
- **Why:** the problem or request (who reported it, example file/screenshot)
- **What:** the behaviour the user now sees
- **How:** implementation approach and key decisions (alternatives rejected and why)
- **Files:** main files added/changed
- **Verified:** tests added/run, manual checks, real files used
- **Notes:** limitations, follow-ups
```

---

## [Unreleased]

_Nothing yet._

---

## [1.3.2] — 2026-12-23

### Remaining code-review fixes (11 items)
- **Type:** Fixed / Security / Changed
- **Why:** the rest of the full code review after 1.3.1 (two BOM-rule items and nine low-severity items).
- **What / How:**
  1. **Manufacturer change with the same part number** was always rated Minor. Now Minor only for the same company (spelling, suffix like "Inc.", or a known rename/acquisition: Intersil/IDT → Renesas, Linear/Maxim → Analog Devices, Atmel/Micrel/Microsemi → Microchip, Fairchild → onsemi, IR/Cypress → Infineon, Freescale → NXP); any other manufacturer → Review (`ChangeClassifier::sameCompany`).
  2. **Leading zeros** (`00123` → `123`) were treated as number formatting (Minor); now a real change.
  3. **Printing a saved image comparison from History** could include the pictures from the last image viewed. Pictures are only copied when printing from the open viewer; saved entries print sizes only.
  4. **Very large, different binary files** could freeze the app: the readable-text diff is skipped above 20,000 text lines (a notice says so), and Excel row pairing is skipped for very large replaced blocks (rows shown as removed + added).
  5. **Equally similar rows** paired with the last candidate; now the nearest (first) one.
  6. **Folders that could not be opened** were skipped silently; the comparison now lists them under *Folder structure*.
  7. **"Download CUSTOMER (.zip)"** ignored a failed ZIP write and left out online-only/unreadable files without telling: it now fails with a message, and adds `_NOT-INCLUDED.txt` listing what was left out.
  8. **History → Compare again** discarded an uploaded CUSTOMER copy without asking; it now asks first (same question as Reset).
  9. **Web-link downloads** also block 100.64.0.0/10 (carrier-grade NAT / Tailscale) and 198.18.0.0/15.
  10. **Uploads:** a resent chunk (first answer lost) no longer fails with "out of sync" or counts twice toward the size limit; single-file upload of a name starting with a dot works.
  11. **More than 1000 files** can be copied in one go (sent in batches of 500).
- **Files:** `src/Diff/ChangeClassifier.php`, `src/Diff/SheetRowDiff.php`, `src/Diff/BinaryDiff.php`, `src/Filesystem/FolderScanner.php`, `src/Compare/FolderComparator.php`, `src/Archive/ZipBuilder.php`, `src/Net/UrlDownloader.php`, `src/Source/SourceController.php`, `public/assets/js/comparison.js`, `public/assets/js/report.js`, `public/assets/js/diff-viewer.js`, `public/assets/js/sources.js`, `src/Application.php`, tests: `tests/Diff/ChangeClassifierTest.php`, `tests/Diff/SheetRowDiffTest.php`, `tests/Net/UrlDownloaderTest.php`
- **Verified:** 91 PHPUnit tests (4 new; they fail on the old code). Live server: comparison returns the unreadable-folder list; an upload with a resent chunk gives the correct file; a `.notes.txt` upload is accepted; ZIP download works.
- **Notes:** not checked by an automated test: unreadable folders (needs Windows permission changes), the ZIP `_NOT-INCLUDED.txt` with online-only files, copy batching above 1000 files, and the History print / Compare-again confirm in a browser.

---

## [1.3.1] — 2026-12-23

### Seven fixes from a full code review
- **Type:** Fixed / Security
- **Why:** a read-only review of the whole project (code-reviewer agent) found 18 issues; the 7 most serious were checked against the code and fixed.
- **What / How:**
  1. **Copy could write to the wrong folder.** An expired upload (deleted 24 h after creation, even while in use) silently fell back to the configured folder, so *Copy* could overwrite files there. Now `SourceManager::roots()` refuses a chosen source that is gone, touches temporary containers when used (expiry counts from last use), and `api/copy.php` only copies when the folders match the comparison (`roots_id` fingerprint returned by `api/compare.php`).
  2. **Names differing only in capitals** (`Bom.csv` / `bom.csv`) showed as Missing + Extra, and copying overwrote the "extra" file. On Windows files and folders are now matched case-insensitively.
  3. **Apache/XAMPP:** `.htaccess` also blocks `storage` (history), `installer`, `bin`, `docs`, `.git`, `.github`, `.claude`.
  4. **DNS rebinding:** the `Host` check now applies to every request to the built-in PHP server (also `run.bat`), not only the installed app: `localhost` or an IP address only (`Request::isTrustedHost`).
  5. **Worksheet named with digits only** (`2024`) broke the Excel view (int array key → TypeError); cast to string.
  6. **File named with digits only** in the top folder could make the folder comparison fail; paths are always strings (`FolderComparator`, `ZipBuilder`, `CloudFileHydrator`).
  7. **Uninstall from a copied exe** deleted the folder the exe ran from; it now refuses unless it runs from the real installation folder.
- **Files:** `src/Source/SourceManager.php`, `public/api/compare.php`, `public/api/copy.php`, `public/assets/js/comparison.js`, `src/Compare/FolderComparator.php`, `src/Archive/ZipBuilder.php`, `src/Cloud/CloudFileHydrator.php`, `src/Diff/ExcelDiff.php`, `src/Http/Request.php`, `src/bootstrap.php`, `.htaccess`, `installer/src/Launcher.cs`, `src/Application.php`, tests: `tests/Compare/FolderComparatorTest.php`, `tests/Diff/DiffServiceTest.php`, `tests/Http/RequestTest.php`, `tests/Source/SourceManagerTest.php`, `tests/TestCase.php`
- **Verified:** 87 PHPUnit tests (13 new); the new tests fail on the old code. Live server: a request with a foreign `Host` → 403, a normal one → 200; a copy with a stale `roots_id` is refused with a clear message. `Launcher.cs` compiles.
- **Notes:** not yet fixed from the review: manufacturer change with the same part number rated Minor, leading zeros in part numbers rated Minor (both BOM-rule decisions), and 9 low-severity items.

### One-click installer build (`build.bat`)
- **Type:** Added
- **Why:** user request: a file that builds a new setup `.exe` with the latest changes.
- **What:** double-click `build.bat` → builds `installer\dist\FolderCompare-Setup.exe` and opens that folder; stops with a clear message if the build fails.
- **How:** reads the version from `public const VERSION` in `src/Application.php` and passes it to `installer\build.ps1`, so the app and the setup can no longer get different version numbers (the script alone defaults to 1.0.0).
- **Files:** `build.bat`, `README.md`, `CHANGELOG.md`
- **Verified:** ran it: setup 1.3.0 built, self-test passed.

### CLAUDE.md coding guidelines
- **Type:** Added
- **Why:** user request: use the community "andrej-karpathy-skills" guidelines for AI-assisted work on this project.
- **What:** `CLAUDE.md` in the project root (think before coding, simplicity first, surgical changes, goal-driven execution); loaded automatically by Claude Code.
- **How:** copied unchanged from github.com/forrestchang/andrej-karpathy-skills (`CLAUDE.md`, main branch).
- **Files:** `CLAUDE.md`, `CHANGELOG.md`
- **Verified:** file reviewed before adding: guidelines text only, no commands.

### Project presentation: README, screenshots, CI, licence
- **Type:** Added
- **Why:** user request: make the repository understandable and attractive for recruiters and other visitors.
- **What:** README opens with badges, the problem the tool solves, a screenshot, a feature list, three more screenshots and an "Engineering highlights" section, before the existing manual. Screenshots in `docs/screenshots/`. GitHub Actions runs the PHPUnit suite on every push and pull request. MIT licence (`LICENSE`, `composer.json`).
- **How:** screenshots taken in headless Edge from the demo data only, served from a temporary drive letter (`X:`) with neutral user and computer names, so no local paths or names appear. CI runs on `windows-latest`, because the app targets Windows and the tests use Windows paths.
- **Files:** `README.md`, `docs/screenshots/*.png`, `.github/workflows/tests.yml`, `LICENSE`, `composer.json`, `CHANGELOG.md`
- **Verified:** `composer validate`; 74 tests pass locally; screenshots checked for private data. The workflow itself runs for the first time on the next push.

### Documentation: how it works, problems solved
- **Type:** Added
- **Why:** user request: show the design thinking and problem solving behind the project, not only the features.
- **What:** `docs/how-it-works.md`: architecture, folder comparison, viewer chain, Excel row view, change rating, history and the Windows app, each with a Mermaid diagram that GitHub renders, plus a table of security measures. `docs/problems-solved.md`: six real problems (unreadable BOM diffs, Dropbox online-only files, Excel 4.0 files, the failing update, the OPcache conflict, safe downloads), each with cause, fix and measured result. Linked from the README.
- **How:** written from the code and the CHANGELOG; every number is taken from a recorded verification. Claims checked against the code (viewer extensions, CSP header, which security cases have automated tests).
- **Files:** `docs/how-it-works.md`, `docs/problems-solved.md`, `README.md`, `CHANGELOG.md`

---

## [1.3.0] — 2026-12-12

### Comparison history
- **Type:** Added
- **Why:** user request: a history that is easy for every user and stores enough information to look back at what was compared, by whom, and what was found.
- **What:** a **🕘 History** tab. Every folder and file comparison is saved automatically with date/time, person (name typed once in **Your name**, else the Windows user) and computer, both sides (path or upload/download label, size), the result summary and the full result. Files opened with *View diff* during a folder comparison and every *Copy* (files, person, failures) are added to that comparison's entry. The list is searchable (file, folder, path, person, note) and filterable (Folders / Files). An entry shows what was compared, the result, the files that need review, the files opened and copied, and a note field; it can **View** saved differences (works after the files changed or were deleted), **Print** the report again (with the original date, person and note), **Compare again** (local paths), or be deleted. `#history/<id>` links open an entry directly.
- **How:** `History\HistoryStore` keeps one `<id>.json` (full entry) and one `<id>.meta.json` (list summary + search text) per entry, written atomically, updates under a lock file, ids validated by pattern (no path input from the browser), pruned by age/count on each new entry. `History\HistoryRecorder` is called by `api/compare.php`, `diff.php`, `copy.php`, `files.php`; it stores the current folder-comparison id in the session and never lets a history error break a comparison (logged instead). Results larger than `history.max_result_bytes` keep only the summary. New `api/history.php` (list / get / note / delete). Frontend `history.js`; `report.js` accepts saved sources and a context (compared date, person, note); `diff-viewer.js` can show a saved result read-only (images: sizes only, as image files are not stored). Installed app: history in `%LOCALAPPDATA%\FolderCompare\history`, kept on update and uninstall.
- **Files:** `src/History/HistoryStore.php`, `src/History/HistoryRecorder.php`, `public/api/history.php`, `public/api/compare.php`, `public/api/diff.php`, `public/api/copy.php`, `public/api/files.php`, `src/Config.php`, `config/config.php`, `src/Application.php`, `public/assets/js/history.js`, `public/assets/js/main.js`, `public/assets/js/api.js`, `public/assets/js/state.js`, `public/assets/js/diff-viewer.js`, `public/assets/js/report.js`, `public/assets/js/sources.js`, `public/assets/js/files.js`, `public/assets/css/app.css`, `public/assets/css/report.css`, `templates/index.php`, `installer/src/Launcher.cs`, `tests/History/HistoryTest.php`, `tests/TestCase.php`, `.gitignore`
- **Verified:** 74 PHPUnit tests (8 new: create/list/search, note update, delete, pruning, invalid ids, recorder linking views and copies, large-result summary, Excel level summary, titles). Live API check on the demo data: compare → entry with name (incl. non-ASCII), View diff attached, note saved and searchable, invalid id and missing CSRF token rejected. Headless Edge screenshots of the list, a folder entry and a file entry; reprinted folder and Excel reports show the original date, person and note; no JavaScript errors.
- **Notes:** the typed name is a label, not a login. Uploaded/downloaded sources cannot be compared again (their files are temporary). Bug found while testing and fixed before release: a note passed at creation was overwritten by the defaults.

---

## [1.2.0] — 2026-12-12

### Printable change reports (print or save as PDF)
- **Type:** Added
- **Why:** user request: a report that can be printed so people can easily see what changed.
- **What:** **🖨 Print report** in the diff viewer (both modes) and in the folder toolbar opens a clean report page; the browser's print dialog prints it or saves it as PDF. File report: what was compared (names, locations, sizes, dates), summary boxes, then for Excel the rows grouped **Important → To review → Minor** (new/removed rows count as important) with plain-language details; for text/PDF/Word the changed lines; archive entries; images with the pixel-difference picture; binary summary. Folder report: both folders, counts, missing/extra folders, every non-identical file grouped by status. Every report: date/time, app version, "Page X of Y", a **sign-off box** (Reviewed by / Approved by / Date / Comments). Levels are written as text (IMPORTANT / REVIEW / MINOR) so they survive a black-and-white printer. A toolbar that is not printed toggles minor changes / identical files.
- **How:** `report.js` builds the report as an HTML string from the result already on screen (no second request), every value HTML-escaped; `report.css` holds A4 print styles (repeating table headers, rows kept together, `@page` margin boxes for page numbers). `Application::VERSION` is passed to the page for the report header.
- **Files:** `public/assets/js/report.js`, `public/assets/css/report.css`, `public/assets/js/diff-viewer.js`, `public/assets/js/comparison.js`, `public/assets/js/state.js`, `public/assets/js/main.js`, `templates/index.php`, `public/index.php`, `src/Application.php`, `public/assets/css/app.css`
- **Verified:** reports printed to PDF with headless Edge and checked page by page: real customer BOM (3 pages, page numbers, sign-off), PDF drawing (1 page), demo folder comparison (2 pages). App page loads without JavaScript errors; 66 PHPUnit tests pass.
- **Notes:** the report window is a pop-up; if the browser blocks it, the app asks to allow pop-ups.

### Documentation brought up to date
- **Type:** Changed
- **Why:** user request after the 1.1.0 release: README and related files still described the pre-release state (copy-only install, 58 tests, no publishing steps).
- **What:** README — GitHub download link (`releases/latest`), 66 tests, Excel step 5 (change rating), installed-app OPcache note, release checklist with the public-repository check, `git push` + `gh release create` and the no-force-push rule, two new troubleshooting rows (failed update from 1.0.1/1.0.2, change folded away as Minor). `composer.json` — description, homepage and support links.
- **Files:** `README.md`, `composer.json`, `CHANGELOG.md`
- **Verified:** `composer validate`; links point to the existing repository and release.

---

## [1.1.0] — 2026-12-09

### Excel BOMs: important changes highlighted, minor ones folded away
- **Type:** Added
- **Why:** comparing a customer BOM, Rev B → Rev C, still showed noise: for U801 the same approved parts had only moved between the Manufacturer and Alt Mfg columns (plus packaging suffixes `-T`, `#PBF`/`#TPBF` and Intersil → Renesas), yet it showed 5 changes; U703 changed only its library name (DesignItemId). Users asked to see the changes that actually matter.
- **What:** every change gets a level — **Important** (main part replaced or approved part removed, designator, quantity, value/part number, new/removed rows), **Review** (new alternate, description …) or **Minor** (same parts reordered, alternate became main part, packaging/ordering suffix, manufacturer renamed for the same part number, library/footprint name, cost, distributor, capitalisation/spacing). The view opens on **Needs review**; minor changes are folded into "+ n minor changes"; a **Minor only** filter, level badges per row, a summary line ("3 important, 8 to review and 2 minor") and "Most changes are in" now counting only changes that matter (approved-part changes as one entry).
- **How:** new `ChangeClassifier`: pairs manufacturer and part-number columns into approved-source slots by header name (Manufacturer/Manufacturer PN, Alt Mfg n/Alt Mfg n PN, MFG/MFG P/N (n), MPN), compares a row's sources as a set matched by normalised part number (exact, then packaging-suffix variants), then rates the remaining fields by header name. `SheetRowDiff` adds `level`/`items` to changed rows and `change_levels` per sheet; `excel-view.js` renders the items.
- **Files:** `src/Diff/ChangeClassifier.php`, `src/Diff/SheetRowDiff.php`, `public/assets/js/excel-view.js`, `public/assets/css/app.css`, `tests/Diff/ChangeClassifierTest.php`
- **Verified:** 66 PHPUnit tests (7 new, built from the real BOM rows). Real customer BOM, Rev B → Rev C: 13 changed rows → 3 important (BAT701 battery replaced, J301 quantity 4 → 3, U503 553MILFT removed), 8 to review, 2 minor (U703, U801); screenshot checked in headless Edge.
- **Notes:** the rules (which headers count as important / minor, which suffixes are packaging codes) are constants at the top of `ChangeClassifier.php`. `553MILFT` vs `553MLFT` stays a real difference.

---

## [1.0.3] — 2026-12-01

### Installer: update failed with "Please close Folder Compare"
- **Type:** Fixed
- **Why:** updating 1.0.1 → 1.0.2 failed although the app was not running. The OPcache file cache added in 1.0.1 (`cache\opcache\…`) mirrors the full source path of every PHP file, creating 67 paths of up to 286 characters — over Windows' 260-character limit, which .NET Framework's `Directory.Delete` cannot remove. Setup then reported the misleading "close Folder Compare" message, after the program files had already been deleted (broken install until a successful update).
- **What:** updates and uninstall complete again; no more over-long paths are created.
- **How:** (1) removed `opcache.file_cache` — the private per-installation `opcache.cache_id` alone prevents the original ASLR conflict, because only one server runs per installation and it is stopped before updates; (2) `Installation.TryDeleteDirectory` falls back to `cmd rd /s /q "\\?\path"` (long-path form), also used by the uninstaller, so existing 1.0.1/1.0.2 installs with the cache folder update cleanly; (3) clearer error message naming the folder.
- **Files:** `installer/src/Common.cs`, `installer/src/Launcher.cs`, `installer/src/Setup.cs`, `installer/php.ini`, `installer/build.ps1`
- **Verified:** see the 1.0.3 release check (repair of the broken install on the reporting PC, update over a simulated 1.0.2 long-path cache, app start).

---

## [1.0.2] — 2026-12-01

### Published on GitHub
- **Type:** Changed
- **Why:** share the project publicly at github.com/nishanvaghani/folder-compare, with the installer as a download.
- **What:** public repository; `FolderCompare-Setup.exe` attached to the GitHub release.
- **How:** customer names, job numbers and local paths replaced with generic examples in the changelog, code comments and tests; Composer package renamed `nishanvaghani/folder-compare`; `.gitattributes` keeps demo data and binary files byte-exact (line-ending conversion would corrupt the demo PDF); installer rebuilt from the cleaned sources.
- **Files:** `CHANGELOG.md`, `README.md`, `composer.json`, `composer.lock`, `src/Source/InputResolver.php`, `tests/Source/InputResolverTest.php`, `.gitattributes`, `.gitignore`
- **Verified:** 58 tests pass; scan finds no customer references; 124 files (0.5 MB) staged, no `vendor/` or build output.

### All-formats test, scanned PDF fallback
- **Type:** Fixed
- **Why:** the user asked whether every file format had been tested — only about half had been.
- **What:** a PDF without a text layer (scanned drawing) now shows the binary view (embedded text + hex differences) with a clear note, instead of raw PDF drawing operators in the text viewer.
- **How:** `DiffService` no longer offers the text fallback for formats that are never plain text (PDF, OOXML/OpenDocument, ZIP-based, archives, images). `.xls` keeps it, because HTML/tab-separated exports use that extension.
- **Files:** `src/Diff/DiffService.php`, `tests/Diff/DiffServiceTest.php`
- **Verified:** generated MASTER/CUSTOMER pairs for 26 formats not covered before — xls (BIFF8), xlsm, ods, csv, pptx, docm, odt, odp, vsdx, UTF-16 and Windows-1252 text, xml, drill file, jpg, gif, bmp, webp, jar, epub, doc, xlsb, rar, 7z, scanned PDF, empty file, no extension: 26/26 use the expected viewer and show the actual change. 59 PHPUnit tests pass.
- **Notes:** doc, xlsb, rar and 7z were synthetic files with the right file signatures (no tools on this PC create real ones); they correctly use the binary view.

---

## Feature implementation flow (overview)

```text
0.1.0  original prototype: fixed folders, file list, Excel cell diff, copy
  │
0.2.0  stabilised: text-diff crash fixed, faster compare, filters, run.bat
  │
0.3.0  choose sources: upload folder/ZIP, web link, server path, download result
  │
0.4.0  local/Dropbox paths in one box + Dropbox "online-only" files
  │
0.5.0  restructured project (public/ src/ tests/) + every file format + Excel 4.0 + demo data
  │
0.6.0  "Compare two files" mode
  │
0.7.0  readable Excel row-by-row view
  │
1.0.0  one-click Windows installer
  │
1.0.1  Excel columns matched by header name, OPcache fix
  │
1.0.2  published on GitHub, all formats tested, scanned-PDF fallback
  │
1.0.3  installer update fix (over-long OPcache paths)
  │
1.1.0  Excel: important / review / minor levels, approved parts compared as a set
  │
1.2.0  printable change reports (print / save as PDF) with sign-off box
  │
1.3.0  History tab: every comparison saved (who, when, result, files opened/copied, note)
  │
1.3.1  code-review fixes (copy safety, case-insensitive names, Host check), build.bat, docs and CI
1.3.2  remaining review fixes (manufacturer rule, leading zeros, uploads, ZIP notice, large-file limits)
```

---

## [1.0.1] — 2026-12-01

### Excel: columns matched by header name
- **Type:** Fixed
- **Why:** comparing two versions of a customer BOM (`…Rev 02.xlsx`) showed nonsense such as *MFG P/N: VENKEL → CR0402-16W-1001FT*. One file had an extra empty column before `MFG`, so all manufacturer columns were one letter further right; columns were matched by letter (H ↔ H). Many rows also showed as New/Removed because `reference_designator` (underscore) was not recognised as the row identifier.
- **What:** columns are paired by header name wherever they are; repeated headers (`MFG`, `MFG P/N`) by occurrence and shown as "MFG (2)"; columns present in only one file are listed; a blue note explains when the layout differs; the header row is no longer compared as data.
- **How:** `SheetRowDiff` detects the header row on each side separately → builds match keys (`normalised name + occurrence`, untitled columns by order) → merges the column order (CUSTOMER order, MASTER-only columns inserted after their left neighbour) → re-keys rows from letters to match keys before row alignment. Falls back to letter matching when one side has no header. Identifier column chosen by normalised name (ref des → item number → part number → MPN) and must be ≥60 % filled, ≥90 % unique and not plain line numbers.
- **Files:** `src/Diff/SheetRowDiff.php`, `public/assets/js/excel-view.js` (layout note, column letters "H → I"), `public/assets/css/app.css`, `tests/Diff/SheetRowDiffTest.php`, `tests/Diff/DiffServiceTest.php`
- **Verified:** 58 PHPUnit tests (new: shifted empty column, columns only in one file, line numbers not used as identifier). Real files: Dropbox vs Desktop copy → 0 changes (12 columns moved, explained); history vs current → exactly 2 changed rows (C26, R62) instead of 547 cell differences.

### Installer: OPcache conflict between PHP copies
- **Type:** Fixed
- **Why:** the build self-test failed with *"Opcode handlers are unusable due to ASLR"* while the installed 1.0.0 was running — Windows OPcache shares memory between processes of the same PHP build. Would also hit users during updates.
- **How:** `FolderCompare.exe` passes a private `opcache.cache_id` per installation and `opcache.file_cache` in the program folder (replaced on update); `php.ini` sets `opcache.file_cache_fallback=1`. Build self-test uses its own cache id and now waits until the server answers (up to 15 s) instead of a fixed delay.
- **Files:** `installer/src/Launcher.cs`, `installer/php.ini`, `installer/build.ps1`
- **Verified:** build self-test passes while the installed 1.0.0 is running.

---

## [1.0.0] — 2026-12-01

### One-click Windows installer
- **Type:** Added
- **Why:** non-technical users must install the app on other PCs without PHP, Composer or command lines.
- **What:** `FolderCompare-Setup.exe` (~16 MB): Install → Finish; per-user (no admin rights); Start-menu and desktop shortcuts; entry in Settings → Apps; `/silent` for IT. `FolderCompare.exe` starts the bundled PHP server hidden on `127.0.0.1:47815`, opens the app in an Edge app window (fallback: default browser), tray icon with Open / Quit, single instance. Uninstall removes program, data (except own `config.php`), shortcuts and registry entry.
- **How:** C# 5 / .NET Framework 4.8 compiled with the `csc.exe` that ships with Windows (no extra tooling). Payload (app with production `vendor/`, trimmed PHP with 7 extensions + app-local VC++ runtime, demo data) embedded as a resource in the setup exe; extracted with zip-slip protection. App gets `FOLDER_COMPARE_DESKTOP=1` and `FOLDER_COMPARE_DATA`; `config/config.php` reads overrides from the data folder; `src/bootstrap.php` rejects foreign `Host` headers in desktop mode (DNS-rebinding protection).
- **Files:** `installer/build.ps1`, `installer/src/Setup.cs`, `installer/src/Launcher.cs`, `installer/src/Common.cs`, `installer/php.ini`, `installer/make-icon.ps1`, `installer/assets/app.ico`, `public/assets/favicon.png`, `config/config.php`, `src/bootstrap.php`, `.gitignore`
- **Verified:** silent install (3 s, 860 files) → app start without console window → demo compare, Excel and PDF diffs via the bundled PHP → not reachable from the network → second launch reuses the instance → silent uninstall removes everything. Setup window checked by screenshot.
- **Notes:** the installer is not code-signed (SmartScreen warning on first run).

---

## [0.7.0] — 2026-11-30

### Readable Excel comparison (row by row)
- **Type:** Changed
- **Why:** the cell-by-cell list (e.g. 858 differences for Rev E2 vs Rev F of a customer BOM) was unreadable for non-technical users; one inserted row made every cell below it "changed".
- **What:** plain-English summary, one line per row identified by its designator, New / Removed / Changed colours, a **What changed** column (~~old~~ → **new**), filters, sheet tabs, unchanged rows and all columns on request; the old cell list kept under *Advanced*.
- **How:** new `SheetRowDiff`: header detection → identifier column → row alignment with `sebastian/diff` LCS on row signatures → pairing of removed/added rows by identifier or ≥50 % equal values. Frontend renderer split into `excel-view.js`.
- **Files:** `src/Diff/SheetRowDiff.php`, `src/Diff/ExcelDiff.php`, `public/assets/js/excel-view.js`, `public/assets/js/diff-viewer.js`, `public/assets/css/app.css`, `tests/Diff/SheetRowDiffTest.php`
- **Verified:** real customer BOM: 858 cell differences → 6 new, 6 removed, 33 changed, 125 unchanged rows; rendering checked in headless Edge screenshots.

---

## [0.6.0] — 2026-11-30

### Compare two individual files
- **Type:** Added
- **What:** second mode *Compare two files*: File A / File B by path, link or upload; different names and formats allowed; Swap; identical files reported.
- **How:** `FileSelection` (session) + `SelectedFile`; uploads reuse the chunked folder upload with `target: file`; `DiffService::diffFiles()` tries viewers for both extensions; `api/files.php`; image previews via `api/file.php?mode=selected`; shared `upload.js`; diff viewer split into load/render; mode switch kept in the URL hash (`#files`).
- **Files:** `src/Source/FileSelection.php`, `src/Source/SelectedFile.php`, `src/Source/SourceController.php`, `src/Diff/DiffService.php`, `public/api/files.php`, `public/assets/js/files.js`, `public/assets/js/upload.js`, `templates/partials/file-card.php`, `templates/index.php`
- **Verified:** tests for different names/formats and identical files; live API checks (PDF, Word, image, upload, swap, a real customer BOM); page loaded in headless Edge without JavaScript errors.

---

## [0.5.0] — 2026-11-30

### Project restructured
- **Type:** Changed
- **What:** flat PHP files replaced by `public/` (web root), `src/` (PSR-4 classes), `config/`, `templates/`, `tests/`, ES-module JavaScript; `run.bat` serves `public/` only.
- **How:** `Application` service container, `Http\Api` runner (CSRF + JSON errors), `AppException` for user-facing errors, typed `Config`, `Side` enum, PHPUnit suite.
- **Notes:** XAMPP URL is now `…/folder-comparison-php/public/` (root `index.php` redirects).

### Every file format shows its differences
- **Type:** Added
- **Why:** user request — no "no viewer for this format" messages.
- **How:** `DiffService` viewer chain with fallbacks; PDF via `smalot/pdfparser`; Office/OpenDocument XML text; RTF stripper; ZIP entry diff; image dimensions + browser pixel overlay; universal `BinaryDiff` (embedded ASCII/UTF-16 strings + hex rows); UTF-16 / Windows-1252 text decoding.
- **Files:** `src/Diff/*`, `src/Diff/Extractor/*`, `public/api/file.php`, `public/assets/js/diff-viewer.js`

### Excel 4.0 (.XLS) files
- **Type:** Fixed
- **Why:** a customer `.XLS` BOM failed with "Unable to identify a reader" — it is an Excel 4.0 (BIFF4) file, unsupported by PhpSpreadsheet.
- **How:** `LegacyXlsReader` reads BIFF2–4 records (numbers, labels, RK, booleans, formula results); formulas compared by saved results when one side is legacy; single-sheet workbooks compared even if the sheet was renamed; unreadable "Excel" files fall back to text/binary.

### Demo data
- **Type:** Changed
- **What:** real customer files moved out of the project (kept outside the repository); `test-data/` generated with fictional product DEMO-1001 covering every status and format (`composer demo-data`).
- **Files:** `src/Demo/DemoDataGenerator.php`, `bin/generate-demo-data.php`

---

## [0.4.0] — 2026-11-30

### Local and Dropbox paths, online-only files
- **Type:** Added
- **What:** one *Folder path / URL* box accepts `D:\…`, quoted paths, `\\server\share`, `file:///`, local ZIP files and web links. Dropbox/OneDrive *online-only* files get their own status and a *Download online-only files & compare* button.
- **How:** input detection (`InputResolver`); cloud placeholders detected as entries that are neither file nor folder on Windows; downloaded by reading them through PowerShell/.NET, which makes the sync client fetch them.
- **Verified:** a real local job folder vs its Dropbox copy (28 online-only files downloaded, then 28 identical, 1 different, 25 missing).

---

## [0.3.0] — 2026-11-30

### Choose sources: upload, ZIP, web link, server path
- **Type:** Added
- **How:** chunked raw uploads (bypass PHP upload limits); safe ZIP extraction; SSRF-protected URL downloader (Dropbox/Google Drive link conversion); workspace containers with TTL; *Download CUSTOMER (.zip)*.

---

## [0.2.0] — 2026-11-30

### First improvements
- **Type:** Fixed / Changed
- **What:** text diff crashed for every text file (`sebastian/diff` 5+ requires an output builder) — fixed with 3-line context; hashing skipped when sizes differ; `desktop.ini`, `Thumbs.db`, Office lock files ignored; PHP warnings no longer break JSON; session lock released early; status filters, search, copy failures shown on the page; `run.bat`.

---

## [0.1.0] — before 2026-11-30

Original prototype: compare two fixed folders from `config.php` by SHA-256, list identical/different/missing/extra files, Excel cell-by-cell comparison, line diff for text, copy MASTER → CUSTOMER with verification, CSRF protection.
