/**
 * Shared, mutable application state.
 */
export const state = {
    /** CSRF token sent with every API request. */
    csrf: '',
    /** App version, shown on printed reports. */
    version: '',
    /** Name typed by the user; saved with every History entry. */
    userName: '',
    /** Active sources per side: {master: {...}, customer: {...}} */
    sources: {},
    /** Rows returned by the last folder comparison. */
    rows: [],
    /** Files chosen for "Compare two files": {master: {...}|null, customer: {...}|null} */
    files: {master: null, customer: null},
    /** Active mode: 'folders' | 'files' | 'history' */
    mode: 'folders',
    /** Active status filter of the file table. */
    filter: 'all',
    /** Paths selected for copying. */
    selected: new Set(),
};

/** Statuses whose files can be copied from MASTER to CUSTOMER. */
export const COPYABLE_STATUSES = ['missing', 'different'];

/** Files that are never uploaded or compared. Keep in sync with config/config.php. */
export const IGNORED_FILE = /^(desktop\.ini|thumbs\.db|\.ds_store)$|^~\$/i;

export function isCopyable(file) {
    return COPYABLE_STATUSES.includes(file.status);
}
