// Product refs may point at a product stored in another post (Site products):
// { module_id, unique_id, post_id }. A ref is "foreign" when its post_id is set
// and differs from the post being edited; its key then carries the post so the
// same item in two posts stays two different bindings. Refs to the current post
// keep the old "module:uid" key.

export function getProductKey(moduleId, uniqueId) {
    return `${String(moduleId || "")}:${String(uniqueId || "")}`;
}

export function isForeignRef(ref, currentPostId) {
    const refPostId = Number(ref?.post_id) || 0;
    const postId = Number(currentPostId) || 0;
    return refPostId > 0 && postId > 0 && refPostId !== postId;
}

export function getRefKey(ref, currentPostId) {
    const key = getProductKey(ref?.module_id, ref?.unique_id);
    return isForeignRef(ref, currentPostId) ? `${Number(ref.post_id)}/${key}` : key;
}
