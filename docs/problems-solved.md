# Problems solved

Real problems found while building and using Folder Compare on production files, with the cause, the fix and the
measured result. Details for each are in the [CHANGELOG](../CHANGELOG.md); the design is explained in
[How it works](how-it-works.md).

---

## 1. A BOM comparison that nobody could read

**Problem.** Comparing two revisions of a customer BOM produced **858 cell differences**. Engineers could not tell what
had actually changed.

**Cause.** Three separate effects stacked on top of each other:
1. One inserted row moved every row below it, so every cell below looked "changed".
2. In another BOM, one file had an extra empty column before `MFG`. Columns were matched by letter (H with H), so the
   tool compared a manufacturer with a part number. The `reference_designator` column was not recognised as the row
   identifier either.
3. Even with correct rows and columns, many "changes" did not matter: the same approved parts in a different column
   order, packaging suffixes like `-T` or `#PBF`, a manufacturer renamed after an acquisition.

**Fix.** Three steps, released one by one:
1. **Rows:** align rows with a longest-common-subsequence algorithm (the method behind text diffs), then pair removed
   and added rows that share an identifier or most of their values.
2. **Columns:** detect the header row on each side and match columns by name, wherever they are.
3. **Meaning:** compare each row's approved parts as a set, by part number, and rate every change *Important*,
   *Review* or *Minor*.

**Result.**
- 858 cell differences became 6 new, 6 removed and 33 changed rows, with 125 rows shown as unchanged.
- A BOM with a shifted column went from **547 cell differences to the 2 rows that really changed**.
- On a later revision, 13 changed rows were sorted into 3 important, 8 to review and 2 minor, and the view opens on the
  ones that need review.

---

## 2. Dropbox files that silently disappeared

**Problem.** Comparing a local job folder with its Dropbox copy reported the Dropbox folder as **empty**. It held
29 files.

**Cause.** They were Dropbox *online-only* files: placeholders whose content is still in the cloud. On Windows, PHP
sees them as neither a file nor a folder, so the folder scan skipped them without any error. Every comparison against
a Dropbox folder that was not stored offline was wrong.

**Fix.** The scanner now detects these placeholders and gives them their own status, **online-only**, instead of
dropping them. A button downloads them by reading each file through .NET, which makes the sync client fetch it, and
then compares again.

**Result.** After downloading 28 files (15 MB in 49 s) the comparison was correct: 28 identical, 1 different and 25
missing. A silent wrong answer became a visible, fixable state.

---

## 3. "Unable to identify a reader for this file"

**Problem.** Opening a customer's `.XLS` BOM showed this error instead of a comparison.

**Cause.** The file was in the Excel 4.0 format (BIFF4, from 1992), which the PHP spreadsheet library does not
support. Some CAD and ERP tools still export it.

**Fix.** A small hand-written reader for the BIFF2–4 record format (numbers, text, compact "RK" numbers, booleans and
formula results). More generally, every file now goes through a chain of viewers, and if one fails the next one takes
over, down to a binary view that works for any file.

**Result.** Old `.XLS` files are compared row by row like modern ones, and no file type ends in an error message any
more. A test run with 26 further formats (from ODS and PowerPoint to RAR and UTF-16 text) showed the expected viewer for
every one.

---

## 4. An update that failed although the app was closed

**Problem.** Updating the installed app from 1.0.1 to 1.0.2 failed with *"Please close Folder Compare and try again"*
although it was not running. The failed update had already deleted the program files, so the app was broken.

**Cause.** In 1.0.1 PHP's OPcache was given a file cache that mirrors the full path of every PHP file inside its own
folder. That created 67 paths of up to **286 characters**, over Windows' 260-character limit. The .NET delete call
cannot remove such paths, and the installer reported every delete failure as "the app is still open".

**Fix.**
- Removed the file cache. A private per-installation cache id solves the original problem without it.
- Setup and uninstall now delete with the `\\?\` long-path prefix, so existing broken installs are cleaned up.
- The error message names the folder that could not be removed.

**Result.** The broken installation on the PC that reported it was repaired by running the new setup, and an update
over a simulated old install with the long paths succeeded.

---

## 5. Two PHP servers that could not run side by side

**Problem.** The installer build's self-test failed with *"Opcode handlers are unusable due to ASLR"* while the
installed app was running.

**Cause.** On Windows, OPcache shares memory between all processes started from the same PHP build. A second PHP with a
different memory layout cannot attach to it. Users would have hit this during updates.

**Fix.** The launcher gives each installation its own `opcache.cache_id`, and the self-test uses another one. The
self-test also waits until the server really answers instead of sleeping for a fixed time.

**Result.** The build passes while the installed app is running, and updates no longer collide with the running copy.

---

## 6. Downloading from links safely

**Problem.** Users can paste a web link (for example a Dropbox share link) and the server downloads it. Without care,
that lets anyone make the server fetch internal addresses (SSRF), or upload a small ZIP that expands to fill the disk.

**Fix.**
- Only `http` and `https`. The host name is resolved once and every address is checked against private and reserved
  ranges. The connection is then **pinned to the checked address**, so the name cannot resolve to an internal address
  a moment later (DNS rebinding).
- Redirects are not followed automatically: each redirect target goes through the same checks.
- ZIP files: entry count limit, path traversal rejected for every entry, and the **real decompressed bytes are counted
  while extracting**, because the sizes written in a ZIP header can be faked.

**Result.** Links to `localhost` and private networks are rejected (checked by hand against the running app). `../`
entries in ZIPs are refused and extraction stops at the configured size limit; both are covered by automated tests.
