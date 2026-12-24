// Picks in the Site products tab are kept as product objects keyed by ref key,
// so they survive a new search: find "lego", tick two, find "puzzle", tick one,
// "Add selected" adds all three.

export function toggleSelection(selection, key, product) {
    const next = { ...(selection || {}) };
    if (next[key]) {
        delete next[key];
    } else {
        next[key] = product;
    }
    return next;
}

export function selectedProducts(selection) {
    return Object.values(selection || {});
}
