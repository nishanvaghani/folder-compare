# How Folder Compare works

This page explains the design with diagrams. For setup and usage see the [README](../README.md); for the history of each
feature see the [CHANGELOG](../CHANGELOG.md).

## 1. Architecture

A plain PHP 8.3 application with no framework. The browser loads one page and talks to small JSON endpoints. Every
endpoint goes through the same runner, which checks the CSRF token and turns errors into readable JSON messages.

```mermaid
flowchart LR
    B["Browser<br/>ES modules, no build step"] -->|"JSON + CSRF token"| E["public/api/*.php<br/>compare, diff, copy, files,<br/>source, history"]
    E --> R["Http\Api::run<br/>CSRF check, JSON errors"]
    R --> A["Application<br/>service container"]
    A --> C["Compare\<br/>FolderComparator, FileCopier"]
    A --> D["Diff\<br/>DiffService + viewers"]
    A --> S["Source\<br/>paths, uploads, URLs"]
    A --> H["History\<br/>HistoryRecorder, HistoryStore"]
    S --> W[("Workspace<br/>temporary uploads")]
    H --> F[("storage/history<br/>JSON files")]
```

Only `public/` is reachable from the browser. Source code, configuration, history and uploads live outside it.

## 2. Comparing two folders

```mermaid
flowchart TD
    A["Scan MASTER and CUSTOMER<br/>skip desktop.ini, Thumbs.db, symlinks"] --> B{"File on both sides?"}
    B -- "only MASTER" --> M["missing"]
    B -- "only CUSTOMER" --> X["extra"]
    B -- "cloud placeholder" --> O["online-only<br/>can be downloaded, then compared"]
    B -- both --> S{"Same size?"}
    S -- no --> D["different<br/>no hashing needed"]
    S -- yes --> H{"Same SHA-256?"}
    H -- yes --> I["identical"]
    H -- no --> D
```

Files are only hashed when their sizes match, so a large folder with many changed files is still fast.

## 3. Showing the differences of one file

Every file gets a comparison. Viewers are tried from the most specific to the most general; if one cannot read the
file, the next one takes over and the user sees a note saying so.

```mermaid
flowchart TD
    F["Two versions of a file"] --> E{"Excel?<br/>xlsx, xls, xlsm, ods"}
    E -- yes --> EX["Excel row view"]
    E -- "no / failed" --> T{"Document?<br/>PDF, Word, RTF, PowerPoint"}
    T -- yes --> TX["Extract text, then line diff"]
    T -- "no / failed" --> Z{"Archive?<br/>zip, jar, epub"}
    Z -- yes --> ZX["Files added, removed, changed inside"]
    Z -- "no / failed" --> I{"Image?"}
    I -- yes --> IX["Side by side + red pixel overlay"]
    I -- "no / failed" --> P{"Plain text?<br/>csv, txt, Gerber, XML…"}
    P -- yes --> PX["Line diff"]
    P -- "no / failed" --> BX["Binary: readable strings + hex view<br/>works for any file"]
```

Old Excel 2.x–4.0 files (`.XLS` from the 1990s, still produced by some CAD tools) are read by a small hand-written
BIFF reader, because the spreadsheet library does not support them.

## 4. The Excel row view

A cell-by-cell comparison is useless for BOMs: one inserted line makes every cell below it "changed", and one inserted
column shifts every value to the right. The row view compares spreadsheets the way a person reads them.

```mermaid
flowchart TD
    A["Detect the header row<br/>on each side separately"] --> B["Match columns by header name<br/>repeated names by occurrence"]
    B --> C["Choose the identifying column<br/>Ref Des, then item no., part no., MPN<br/>must be filled and unique, not 1, 2, 3"]
    C --> D["Align rows with a longest common<br/>subsequence, like a text diff"]
    D --> E["Pair removed + added rows<br/>same identifier, or at least half the values equal"]
    E --> F["Rate every change<br/>Important / Review / Minor"]
    F --> G["Summary, filters, printable report"]
```

### Rating a change

Manufacturer and part-number columns (`Manufacturer` / `Manufacturer PN`, `Alt Mfg 1` / `Alt Mfg 1 PN`,
`MFG` / `MFG P/N`, …) are grouped into *approved part* slots. A row's approved parts are compared **as a set, by part
number**, not column by column:

```mermaid
flowchart LR
    O["MASTER row<br/>{TI LM317T, ST LM317T}"] --> CMP{"Compare sets<br/>by part number"}
    N["CUSTOMER row<br/>{ST LM317T, TI LM317T-T}"] --> CMP
    CMP --> R1["same parts, reordered → Minor"]
    CMP --> R2["packaging suffix -T, #PBF → Minor"]
    CMP --> R3["new alternate → Review"]
    CMP --> R4["approved part removed<br/>or main part replaced → Important"]
```

Other columns are rated by their header: designator, quantity and part number are *Important*; library name, cost
and distributor are *Minor*; everything else is *Review*. The rules are constants at the top of
`src/Diff/ChangeClassifier.php`.

## 5. History

```mermaid
sequenceDiagram
    participant U as User
    participant API as api/*.php
    participant R as HistoryRecorder
    participant S as HistoryStore
    U->>API: Compare folders
    API->>R: folderComparison(result)
    R->>S: create entry, remember id in session
    U->>API: View diff of a file
    API->>R: folderFileViewed(path, result)
    R->>S: add to the same entry (with lock)
    U->>API: Copy selected files
    API->>R: copied(files, failures)
    R->>S: add to the same entry
```

Each entry is two JSON files: the full entry and a small summary used for the list and search. Writes are atomic
(temporary file, then rename). If saving history fails, the error is logged and the comparison still works.

## 6. The Windows app

```mermaid
flowchart LR
    S["FolderCompare-Setup.exe<br/>C#, embedded payload"] -->|"extract, no admin rights"| P["User Programs folder<br/>app + trimmed PHP"]
    P --> L["FolderCompare.exe<br/>launcher + tray icon"]
    L -->|"hidden process"| PHP["php -S 127.0.0.1:47815"]
    L --> EDGE["Edge app window"]
    EDGE -->|"HTTP, local only"| PHP
```

- The installer and launcher are C# compiled with the `csc.exe` that ships with Windows, so no extra build tools are
  needed.
- The server listens on `127.0.0.1` only and rejects requests with a foreign `Host` header (DNS rebinding protection).
- `installer/build.ps1` tests the packaged app (PHP extensions, a demo comparison, the host check) before it writes
  the setup file.

## 7. Security measures

| Risk | Protection |
|---|---|
| Another website making requests on the user's behalf | CSRF token on every API request |
| `../` in file names from the browser or inside ZIPs | `PathGuard` rejects traversal, absolute paths and symlinks |
| Web links pointing at internal servers (SSRF) | only http/https; the host is resolved once, private and reserved IPs are blocked, and the connection is pinned to the checked IP so DNS cannot change it; every redirect is checked again |
| ZIP bombs | entry count limit, and the real decompressed bytes are counted while extracting (header sizes are not trusted) |
| Uploaded files opened in the browser | previews are served with a sandboxing Content-Security-Policy |
