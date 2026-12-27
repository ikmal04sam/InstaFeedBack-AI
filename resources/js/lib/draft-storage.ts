function draftKeys(writer: number) {
    try {
        return Object.keys(sessionStorage).filter((key) => key.startsWith('essay:' + writer + ':'));
    } catch {
        return [];
    }
}

export function confirmDraftRemoval(writer: number) {
    return !draftKeys(writer).length || window.confirm('Logging out removes your unsent draft copies in this tab. Log out now?');
}

export function clearDrafts(writer: number) {
    try {
        for (const key of draftKeys(writer)) sessionStorage.removeItem(key);
    } catch {
        // Some browsers block session storage.
    }
}

export function setDraftRecovery(writer: number, enabled: boolean) {
    if (
        !enabled &&
        draftKeys(writer).length &&
        !window.confirm('Turn off recovery and remove all your saved draft copies in this tab? The current text will stay in the editor.')
    )
        return false;
    sessionStorage.setItem('draft-recovery:' + writer, enabled ? 'on' : 'off');
    if (!enabled) clearDrafts(writer);
    return true;
}

export function canSaveDraft(writer: number) {
    try {
        return sessionStorage.getItem('draft-recovery:' + writer) !== 'off';
    } catch {
        return false;
    }
}
