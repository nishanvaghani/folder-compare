# Folder Compare

[![Tests](https://github.com/nishanvaghani/folder-compare/actions/workflows/tests.yml/badge.svg)](https://github.com/nishanvaghani/folder-compare/actions/workflows/tests.yml)
[![Latest release](https://img.shields.io/github/v/release/nishanvaghani/folder-compare)](https://github.com/nishanvaghani/folder-compare/releases/latest)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![Windows](https://img.shields.io/badge/platform-Windows-0078D6?logo=windows&logoColor=white)

**See what really changed between two revisions of an engineering job: every file, every BOM line, in plain language.**

In electronics manufacturing a customer regularly sends a new revision of a job: BOM spreadsheets, Gerbers, drawings,
work instructions, machine programs. Finding what actually changed is slow, and a plain file diff is useless on Excel,
where one inserted line or one moved column makes everything look different. Folder Compare compares the two revisions,
shows the changes that matter first, and produces a printable report for sign-off.

![Excel BOM comparison: changes rated Important, Review and Minor](docs/screenshots/excel-changes.png)

## What it does

- **Compares two folders or two files** from a local or network path, a Dropbox / OneDrive folder, an uploaded folder or ZIP, or a web link.
- **Reads Excel BOMs like an engineer:** rows matched by reference designator, columns matched by header name, and every change rated **Important / Review / Minor**. Approved parts are compared as a set by part number, so reordered alternates or packaging suffixes (`-T`, `#PBF`) are not reported as real changes.
- **Shows real differences in any format:** PDF, Word, RTF, Gerber and text line by line, images pixel by pixel, files inside ZIPs, and a byte view for anything else.
- **Prints a change report** (or saves it as PDF) with a sign-off box.
- **Keeps a history** of every comparison: who, when, the result, the files opened and copied, and notes.
- **Copies** selected files from MASTER to CUSTOMER, checked by SHA-256.
- **Installs in one click on Windows**, with no PHP and no administrator rights needed.

| Folder comparison | Printed report | History |
|---|---|---|
| ![Folder comparison](docs/screenshots/folder-comparison.png) | ![Printed change report](docs/screenshots/printed-report.png) | ![History](docs/screenshots/history.png) |

## Engineering highlights

- **Excel row alignment:** rows are aligned with a longest-common-subsequence algorithm (like a text diff), then removed and added rows are paired as "changed" by identifier or similarity. Header rows are detected automatically and columns are matched by name, so an inserted column does not shift every value. On a real customer BOM this turned 547 cell differences into the 2 rows that really changed. See [How it works](#6-how-it-works).
- **Change rating:** `ChangeClassifier` groups manufacturer and part-number columns into approved-part slots and compares them as a set, normalising packaging suffixes. On a real customer BOM revision, 13 changed rows were sorted into 3 important, 8 to review and 2 minor.
- **Format coverage with fallbacks:** a chain of viewers (Excel, then document text extraction, archive, image, text, binary). Each one hands over to the next if it cannot read the file, so every file shows a comparison. It includes a hand-written reader for the old binary Excel 2.x–4.0 format.
- **Security:** CSRF tokens, path validation (no traversal or symlinks), downloads that block private networks and re-check every redirect, and ZIP extraction protected against path traversal and ZIP bombs.
- **Windows packaging:** a C# installer and launcher bundle a trimmed PHP runtime. The build script tests the packaged app before producing the setup file.
- **Read more:** [How it works](docs/how-it-works.md) (architecture and algorithms, with diagrams) · [Problems solved](docs/problems-solved.md) (real bugs: cause, fix, result).
- **Tested:** 74 PHPUnit tests run on every push with GitHub Actions. The [CHANGELOG](CHANGELOG.md) records why, what, how and how it was verified for every feature.

**Stack:** PHP 8.3 (no framework) · vanilla JavaScript ES modules (no build step) · PhpSpreadsheet · sebastian/diff · smalot/pdfparser · C# / .NET Framework (installer) · PHPUnit · GitHub Actions

- **Download (Windows):** [latest FolderCompare-Setup.exe](https://github.com/nishanvaghani/folder-compare/releases/latest)
- **Current version:** 1.3.2. See [CHANGELOG.md](CHANGELOG.md) for how every feature was built.

---

## Contents
1. [Install on a Windows PC (end users)](#1-install-on-a-windows-pc-end-users)
2. [Using Folder Compare](#2-using-folder-compare)
3. [Supported file formats](#3-supported-file-formats)
4. [Developer setup](#4-developer-setup)
5. [Project structure](#5-project-structure)
6. [How it works](#6-how-it-works)
7. [Configuration](#7-configuration)
8. [Building and releasing the installer](#8-building-and-releasing-the-installer)
9. [Security](#9-security)
10. [Troubleshooting](#10-troubleshooting)

---

## 1. Install on a Windows PC (end users)

1. Download **FolderCompare-Setup.exe** from the [latest release](https://github.com/nishanvaghani/folder-compare/releases/latest)
   (or copy `installer\dist\FolderCompare-Setup.exe` from a build PC — USB stick, email, shared folder).
2. Double-click it → **Install** → **Finish**.
3. Folder Compare opens in its own window. Next time start it from the **Start menu** or the **desktop icon**.

- Nothing else needs to be installed (PHP is included) and **no administrator rights** are needed.
- **Update:** run a newer setup file and click **Update** — settings and data are kept. (Updating from 1.0.1 / 1.0.2 needs setup 1.0.3 or newer; older setups could fail — see Troubleshooting.)
- **Remove:** Settings → Apps → Folder Compare → Uninstall.
- If Windows shows *"Windows protected your PC"* (the file is not code-signed): **More info → Run anyway**.
- While running, a Folder Compare icon sits in the taskbar tray: right-click → **Open** or **Quit**.
- IT deployment: `FolderCompare-Setup.exe /silent` · uninstall: `"%LOCALAPPDATA%\Programs\FolderCompare\FolderCompare.exe" --uninstall --silent`

| What | Where |
|---|---|
| Program | `%LOCALAPPDATA%\Programs\FolderCompare` |
| Data (demo folders, uploads, logs, own `config.php`) | `%LOCALAPPDATA%\FolderCompare` |
| Comparison history (kept on update and uninstall) | `%LOCALAPPDATA%\FolderCompare\history` |
| Server log | `%LOCALAPPDATA%\FolderCompare\logs\server.log` |

---

## 2. Using Folder Compare

The page has two modes (tabs at the top).

### 📁 Compare folders
1. Choose the **MASTER** and **CUSTOMER** folders. Each card accepts:

   | Source | Example |
   |---|---|
   | Local / Dropbox / network folder | `D:\Jobs\Board-1234 REV A`, `C:\Users\you\Dropbox\Customer\Job`, `\\server\share\Job` |
   | Quoted path from Explorer "Copy as path", `file:///` link | `"D:\Jobs\Job 12"`, `file:///D:/Jobs/Job%2012` |
   | Local ZIP file | `D:\Downloads\Job.zip` |
   | Web link | Dropbox / Google Drive share link, direct `.zip` URL |
   | Upload | a whole folder, or a `.zip` (sent in chunks — no size limits from PHP) |

2. Click **Compare folders**. Every file gets a status: **identical**, **different**, **missing** (only in MASTER), **extra** (only in CUSTOMER) or **online-only** (Dropbox/OneDrive file not downloaded yet — use *Download online-only files & compare*). System files such as `desktop.ini` are ignored.
3. Click **View diff** next to a changed file to see its differences.
4. Tick files and click **Copy selected files** to copy MASTER → CUSTOMER. Nothing in CUSTOMER is ever deleted. When CUSTOMER is an uploaded copy, use **Download CUSTOMER (.zip)** to get the updated folder.

### 📄 Compare two files
Choose **File A** (MASTER) and **File B** (CUSTOMER) by path, web link or upload, then **Compare files**. Names and formats may differ (e.g. `BOM rev A.xls` vs `BOM rev B.xlsx`). **⇅ Swap** exchanges A and B. Identical files are reported as identical.

### Reading an Excel comparison
- A plain-English summary: *"CUSTOMER has 3 new rows, 1 removed row and 4 changed rows."* and which columns changed most.
- One line per spreadsheet row, identified by its **reference designator / item number / part number**.
- 🟢 **New** row, 🔴 **Removed** row, 🟡 **Changed** row with a **What changed** column: ~~old value~~ → **new value**.
- Inserted or deleted rows do **not** make the rows below look changed.
- Columns are matched by **header name**, so an extra or moved column does not create false differences; a blue note lists columns that moved or exist in only one file.
- Every change is rated **Important** (main part replaced, approved part removed, designator, quantity, new/removed rows), **Review** (new alternate, description) or **Minor** (same approved parts reordered between Manufacturer / Alt columns, packaging codes such as `-T` / `#PBF`, manufacturer renamed for the same part number, library name, cost). Approved parts are compared as a set, by part number. Minor changes are folded into "+ n minor changes".
- Filters: **Needs review** (default) / All changes / New / Removed / Changed / Minor only, *Show unchanged rows*, *Show all spreadsheet columns*; one tab per worksheet.
- **Advanced** (bottom): the technical cell-by-cell list by cell address.

### 🖨 Printing a change report
Click **🖨 Print report** — in the diff viewer for one file, or in the toolbar after **Compare folders** for the whole folder. A report page opens; click **Print / Save as PDF** and choose a printer, or **Save as PDF** to keep a copy with the job.

- **File report:** what was compared (names, locations, sizes, dates), a summary, then the changes grouped **Important → To review → Minor** (Excel), the changed lines (text, PDF, Word), the files inside an archive, or the images with their differences.
- **Folder report:** both folders, the counts, missing/extra folders and every file that differs, grouped by status.
- Every report shows the date, the app version, page numbers and a **sign-off box** (Reviewed by / Approved by / Date / Comments). Levels are printed as text, so black-and-white printers work too.
- The bar at the top of the report (not printed) can leave out minor changes or add identical files. If nothing opens, allow pop-ups for Folder Compare.

### 🕘 History
Every comparison is saved automatically — nothing to click. Open the **🕘 History** tab to see them, newest first.

- **Your name** (next to the tabs): type it once; it is remembered in this browser and saved with every comparison, so everyone can see who compared what. Without a name, the Windows user name is used.
- **Search** by file or folder name, path, person or note; filter **📁 Folders** / **📄 Files**.
- Each entry keeps: date and time, who and on which computer, both sides (path, or "Uploaded" / "Downloaded from …"), the result summary, the full result, **every file opened** with *View diff* (with its differences), **every copy** (which files, by whom, failures) and a **note**.
- Click an entry to:
  - **🔍 View** saved differences — even if the files have changed or been deleted since;
  - **🖨 Print** the report again — it shows the original comparison date, the person and the note;
  - **↻ Compare again** with the same folders or files (local paths only — uploads and downloads are not kept);
  - add a **note** (e.g. "Approved by customer, ECO 123") or **delete** the entry.
- The address of an open entry (`…#history/<id>`) can be bookmarked or sent to a colleague on the same server.
- Kept for 365 days / 1000 entries (configurable). Very large results (over 5 MB) keep only their summary.

---

## 3. Supported file formats

| Format | What you see |
|---|---|
| Excel `xlsx xlsm xls ods` (incl. Excel 2.x–4.0) | row-by-row view described above |
| Text, Gerber, CSV, pick-and-place, XML, code (UTF-8 / UTF-16 / Windows-1252) | line diff (line-ending-only changes ignored) |
| PDF, Word `docx`, PowerPoint `pptx`, OpenDocument, Visio `vsdx`, RTF | extracted text, line diff |
| ZIP archives | files added / removed / changed inside |
| Images `png jpg gif bmp webp` | side by side + red pixel-difference overlay |
| Anything else (`doc`, `xlsb`, `rar`, firmware, CAD, …) | readable text inside the file + hex view of differing bytes |

If a specialised viewer cannot read a file, the next one is used automatically — the user always gets a comparison, never just an error. Scanned PDFs (no text layer) fall back to the binary view.

---

## 4. Developer setup

Requirements: PHP 8.2+ with `curl`, `fileinfo`, `gd`, `mbstring`, `openssl`, `zip`; Composer.

```powershell
winget install PHP.PHP.8.3        # then create php.ini from php.ini-development and enable the extensions above
composer install
run.bat                           # or: composer serve   (php -S localhost:8000 -t public)
```

Open http://localhost:8000. `test-data/` holds fictional demo folders (product *DEMO-1001*) covering every status and file format.

| Command | Does |
|---|---|
| `composer test` | run the PHPUnit suite (`tests/`, 74 tests) |
| `composer serve` | start the development server on port 8000 |
| `composer demo-data` | regenerate `test-data/` (delete `test-data/MASTER` and `CUSTOMER` first) |
| `build.bat` (or `installer\build.ps1 -Version x.y.z`) | build the Windows installer (section 8) |

Conventions: PHP `declare(strict_types=1)`, one class per file under `src/` (namespace `App\`), user-facing errors as `App\AppException`, JavaScript as ES modules without a build step. Record every change in [CHANGELOG.md](CHANGELOG.md).

---

## 5. Project structure

```text
config/config.php              settings (default folders, limits, security switches)
public/                        web root — the only folder served to browsers
  index.php                    page
  api/                         JSON endpoints: compare, diff, copy, source, files, history, download, file
  assets/css/app.css           styles (sections numbered in the file header)
  assets/js/                   ES modules:
    main.js                      entry point, mode switch
    api.js, state.js, utils.js   API client, shared state, DOM helpers
    upload.js                    chunked uploads, card helpers
    sources.js                   folder source pickers
    comparison.js                folder comparison table, filters, copy
    files.js                     "Compare two files" mode
    diff-viewer.js               diff panel: text, archive, image, binary
    excel-view.js                readable Excel row view
    report.js                    printable change reports (with assets/css/report.css)
    history.js                   History tab: list, search, details, reprint, compare again
templates/                     HTML templates (index, partials/source-card, partials/file-card)
src/                           application code (namespace App\, PSR-4)
  Application.php              service container        bootstrap.php  shared entry point
  Config.php, AppException.php, helpers.php
  Http/        Api (JSON runner), Request, Session
  Security/    Csrf, PathGuard (path validation)
  Filesystem/  FolderScanner, IgnoreRules, FileHasher
  Compare/     FolderComparator, FileCopier, FileStatus
  Diff/        DiffService (viewer chain), ExcelDiff, SheetRowDiff, ChangeClassifier, LegacyXlsReader,
               TextDiff, ArchiveDiff, ImageDiff, BinaryDiff, Extractor/ (PDF, Office, RTF)
  Source/      SourceController, SourceManager, FileSelection, InputResolver,
               Side, FolderSource, SelectedFile
  Archive/     ZipExtractor (safe), ZipBuilder
  History/     HistoryStore (entries on disk), HistoryRecorder (saves every comparison)
  Cloud/       CloudFileHydrator (Dropbox/OneDrive online-only files)
  Net/         UrlDownloader (SSRF-protected)
  Workspace/   temporary storage for uploads/downloads
  Demo/        DemoDataGenerator
installer/                     Windows installer
  build.ps1                    builds dist\FolderCompare-Setup.exe
  src/                         Setup.cs, Launcher.cs (FolderCompare.exe), Common.cs
  php.ini, assets/app.ico, make-icon.ps1
bin/generate-demo-data.php     recreate test-data/
tests/                         PHPUnit tests
test-data/                     fictional demo MASTER / CUSTOMER folders
CHANGELOG.md                   change history and feature implementation flow
```

---

## 6. How it works

**Request flow:** browser (`public/assets/js`) → `public/api/*.php` → `Http\Api::run()` (CSRF check, JSON errors) → services from `Application` → JSON back to the browser.

**Folder comparison** (`Compare\FolderComparator`): both trees are scanned (`FolderScanner`, ignored files and symlinks skipped, cloud placeholders flagged); files present on both sides with equal size are compared by SHA-256, different sizes are "different" without hashing.

**File differences** (`Diff\DiffService`): viewers are tried from most to least specific — Excel → document text extractors → archive → image → text → binary. A failing viewer passes to the next one, and the notice tells the user.

**Excel row view** (`Diff\SheetRowDiff`):
1. Detect the header row on each side.
2. Match columns by normalised header name (repeated names by occurrence; untitled columns by order); without a header on both sides, by column letter.
3. Choose an identifying column (reference designator → item number → part number → MPN) that is filled, unique and not just line numbers.
4. Align rows like lines in a text diff (longest common subsequence), then pair removed/added rows with the same identifier or mostly equal values as "changed".
5. Rate each change (`Diff\ChangeClassifier`): manufacturer and part-number columns (Manufacturer / Manufacturer PN, Alt Mfg n / Alt Mfg n PN, MFG / MFG P/N, MPN) are paired into approved-part slots, and a row's approved parts are compared **as a set, by part number** (exact, then ignoring packaging suffixes such as `-T`, `#PBF`, `#TPBF`). Removed approved part / replaced main part → *Important*, new alternate → *Review*, same parts reordered or renamed → *Minor*. Other columns are rated by header name (designator, quantity, part number → *Important*; library name, cost, distributor → *Minor*; the rest → *Review*). The rules are constants at the top of `ChangeClassifier.php`.

**History** (`History\*`): `api/compare.php`, `diff.php`, `copy.php` and `files.php` hand their result to `HistoryRecorder`, which never lets a failed save break a comparison. A folder comparison creates an entry and remembers its id in the session, so later *View diff* and *Copy* actions are added to that entry. `HistoryStore` writes two JSON files per entry — `<id>.json` (everything) and `<id>.meta.json` (small summary for the list and search) — atomically (temp file + rename), with a lock for updates, and removes entries beyond `history.max_days` / `history.max_entries`. The name comes from the `X-User-Name` header (typed in the page), otherwise the Windows user name.

**Sources** (`Source\*`): the active folder/file per side is stored in the PHP session. Uploads and URL downloads go to a workspace container in `%TEMP%` (or the app data folder when installed), deleted after 24 h.

**Installed app** (`installer/src`): `FolderCompare.exe` starts the bundled `php.exe -S 127.0.0.1:47815` hidden, sets `FOLDER_COMPARE_DESKTOP=1` and `FOLDER_COMPARE_DATA`, opens Edge in app mode (or the default browser) and shows the tray icon. A second launch only reopens the window. OPcache gets a private `opcache.cache_id` per installation (no file cache — it created paths over Windows' 260-character limit); setup and uninstall delete over-long paths with the `\\?\` prefix.

---

## 7. Configuration

`config/config.php`:

| Setting | Purpose |
|---|---|
| `source_folder`, `destination_folder` | folders compared by default |
| `allow_server_paths` | allow typing folder/file paths of the PHP computer (set `false` on shared servers) |
| `allow_private_urls` | allow URL downloads from localhost / private networks |
| `ignored_file_names` | files never compared or copied |
| `workspace.dir`, `workspace.ttl` | where uploads/downloads are stored, and for how long |
| `history.dir`, `history.max_days`, `history.max_entries`, `history.max_result_bytes` | where comparison history is kept (default `storage/history`; installed app: `%LOCALAPPDATA%\FolderCompare\history`), how long, how many, and the largest result saved in full |
| `limits.*` | file sizes, copy count, text-diff size, Excel size / cells / changes shown |

Installed app: create `%LOCALAPPDATA%\FolderCompare\config.php` returning only the settings to override, e.g.

```php
<?php return ['source_folder' => 'D:/Jobs/MASTER', 'destination_folder' => 'D:/Jobs/CUSTOMER'];
```

---

## 8. Building and releasing the installer

**Easiest:** double-click **`build.bat`** in the project folder. It reads the version from `src/Application.php`
(`public const VERSION`), builds the setup file and opens `installer\dist`. To make a new version, change that one line
first.

Or run the script directly:

```powershell
powershell -ExecutionPolicy Bypass -File installer\build.ps1 -Version x.y.z
```

The script: stages the app with production dependencies → copies a trimmed PHP (7 extensions + Visual C++ runtime) → compiles `FolderCompare.exe` → **self-tests** the bundled PHP and app (extensions, demo compare, host check) → packs everything into `installer\dist\FolderCompare-Setup.exe` (~16 MB).
Needs only PHP on the build PC; the C# compiler is part of Windows (.NET Framework 4.8).

**Release checklist**
1. `composer test` passes.
2. Add the version section to [CHANGELOG.md](CHANGELOG.md) (move items out of *Unreleased*).
3. Update *Current version* at the top of this README and `Application::VERSION` in `src/Application.php` (shown on printed reports).
4. Build with the same `-Version`. Close any running setup window first (it locks `installer\dist\FolderCompare-Setup.exe`).
5. Install / update on a test PC, compare the demo folders, uninstall.
6. The repository is **public**: check the changed files contain no customer names, job numbers or local paths.
7. Commit, then push and publish (needs `gh auth login` as the repository owner):
   ```powershell
   git push origin main
   gh release create vX.Y.Z installer\dist\FolderCompare-Setup.exe --title "Folder Compare X.Y.Z" --notes-file notes.md --target main
   ```
   The newest release is marked *Latest*, so https://github.com/nishanvaghani/folder-compare/releases/latest always serves it.

Force pushes are never used. On the maintainer's PC Claude Code asks before every push, pull or `gh` command, refuses them when not logged in to GitHub as the owner, and blocks force pushes (`~/.claude/settings.json` and `~/.claude/hooks/github-guard.ps1`).

---

## 9. Security

- Only `public/` is web-accessible. With Apache/XAMPP point the virtual host at `public/`; the root `.htaccess` blocks private folders as a fallback.
- CSRF token on every request; browser-supplied paths are validated (no `..`, absolute paths or symlinks).
- ZIP extraction blocks path traversal and ZIP bombs; URL downloads block private networks and re-check every redirect; file previews are sandboxed (CSP).
- The installed app listens on `127.0.0.1` only. The built-in PHP server (installed app and `run.bat`) rejects requests whose `Host` header is a domain name rather than `localhost` or an IP address (DNS-rebinding protection).
- **Copy** only writes to the folders that were compared: if a source changed or an upload expired since the comparison, the copy is refused.
- There is **no login**: run it locally or behind your own authentication. The name in History is typed by the user, so it is a label, not proof of identity. On a shared server everyone sees the same history, including the folder paths that were compared.
- History is stored outside `public/` and is only read through `api/history.php` (CSRF-checked, entry ids validated).

---

## 10. Troubleshooting

| Problem | Fix |
|---|---|
| "Windows protected your PC" when installing | More info → Run anyway (installer is not code-signed) |
| "Folder Compare could not start" | open `%LOCALAPPDATA%\FolderCompare\logs\server.log`; quit via the tray icon and start again |
| Update fails: "Please close Folder Compare and try again" (setup 1.0.1 / 1.0.2) | run the [latest setup](https://github.com/nishanvaghani/folder-compare/releases/latest) (1.0.3 or newer) — it removes the over-long cache folder and repairs the installation |
| A change I expected is not listed in an Excel comparison | it was rated *Minor* and folded away: open "+ n minor changes", or use the **All changes** / **Minor only** filter |
| A Dropbox folder shows *online-only* files | click *Download online-only files & compare*, or in Explorer right-click the folder → *Make available offline* |
| "Path not found on this computer" | the path must exist on the PC running the app; check spelling or use upload / a link |
| Excel shows a blue "different column layout" note | informational — columns were matched by header name |
| History entry says "only this summary is saved" | the result was larger than `history.max_result_bytes`; use **Compare again**, or raise the limit |
| **Compare again** is greyed out | one side was an upload or a download, which are not kept — upload or download it again |
| Development server: page shows "Dependencies are not installed" | run `composer install` |
