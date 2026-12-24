import apiFetch from "@wordpress/api-fetch";
import { useEffect, useState } from "@wordpress/element";
import { getRefKey, isForeignRef } from "./productRefKeys";

// Resolve answers live for the whole editor session, shared by every block on
// the page: "contextPostId|refKey" => { status, reason?, product? }.
const cache = new Map();

const cacheKey = (contextPostId, refKey) => `${contextPostId}|${refKey}`;

/**
 * Looks up refs bound from other posts (they are not in this post's product
 * snapshot) via /cegg/v1/site-products/resolve.
 *
 * @param {Array<Object>} refs          Product refs of the block ({module_id, unique_id, post_id?}).
 * @param {number}        currentPostId The post being edited.
 * @return {{ byKey: Object<string, {status: string, reason?: string, product?: Object}>, loading: boolean }} Resolve answers by ref key, and whether any is still pending.
 */
export default function useForeignProductRefs(refs, currentPostId) {
    const foreign = (refs || []).filter((ref) => isForeignRef(ref, currentPostId));
    const keysSignature = foreign.map((ref) => getRefKey(ref, currentPostId)).sort().join(",");
    const [, setVersion] = useState(0);

    useEffect(() => {
        const missing = foreign.filter((ref) => !cache.has(cacheKey(currentPostId, getRefKey(ref, currentPostId))));
        if (!missing.length) {
            return undefined;
        }

        let alive = true;
        apiFetch({
            path: "/cegg/v1/site-products/resolve",
            method: "POST",
            data: {
                context_post_id: currentPostId,
                refs: missing.map((ref) => ({
                    post_id: Number(ref.post_id),
                    module_id: String(ref.module_id || ""),
                    unique_id: String(ref.unique_id || ""),
                })),
            },
        })
            .then((response) => {
                (response?.items || []).forEach((entry) => {
                    cache.set(cacheKey(currentPostId, getRefKey(entry, currentPostId)), entry);
                });
            })
            .catch(() => {
                missing.forEach((ref) => {
                    cache.set(cacheKey(currentPostId, getRefKey(ref, currentPostId)), { status: "unavailable", reason: "error" });
                });
            })
            .finally(() => {
                if (alive) {
                    setVersion((v) => v + 1);
                }
            });

        return () => {
            alive = false;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [keysSignature, currentPostId]);

    const byKey = {};
    let loading = false;
    foreign.forEach((ref) => {
        const key = getRefKey(ref, currentPostId);
        const entry = cache.get(cacheKey(currentPostId, key));
        if (entry) {
            byKey[key] = entry;
        } else {
            loading = true;
        }
    });

    return { byKey, loading };
}
