import apiFetch from "@wordpress/api-fetch";
import { Button, SearchControl, SelectControl, Spinner } from "@wordpress/components";
import { useEffect, useRef, useState } from "@wordpress/element";
import { __, sprintf } from "@wordpress/i18n";
import { addQueryArgs } from "@wordpress/url";
import { formatPrice } from "@cegg/product-manager/formatPrice";
import { getRefKey } from "./productRefKeys";
import { selectedProducts, toggleSelection } from "./siteProductsSelection";

const MIN_QUERY = 2;
const DEBOUNCE_MS = 300;

export function isSiteProductsAvailable() {
    const data = (typeof window !== "undefined" && window.contentEggProductsBlockData) || {};
    const pm = (typeof window !== "undefined" && window.ceggPmConfig) || {};
    return !!(data.isPro ?? pm.isPro);
}

const STATUS_LABELS = {
    draft: __("Draft", "content-egg"),
    pending: __("Pending", "content-egg"),
    private: __("Private", "content-egg"),
    future: __("Scheduled", "content-egg"),
};

/**
 * "Site products" tab: finds products stored in any post of the site and hands
 * them back for binding by reference (the ref keeps the product's own post).
 *
 * @param {Object}   props
 * @param {number}   props.contextPostId Post being edited.
 * @param {string[]} props.existingKeys  Ref keys already bound (productRefKeys.getRefKey).
 * @param {string}   props.replaceKey    Key of the row being replaced, or "".
 * @param {boolean}  props.singleSelect  Pick one and return immediately.
 * @param {Object}   props.moduleLabels  module_id => label.
 * @param {Function} props.onAdd         Receives the picked SiteProduct objects.
 */
export default function SiteProductsPanel({ contextPostId, existingKeys = [], replaceKey = "", singleSelect = false, moduleLabels = {}, onAdd }) {
    const [query, setQuery] = useState("");
    const [moduleId, setModuleId] = useState("");
    const [items, setItems] = useState([]);
    const [nextOffset, setNextOffset] = useState(0);
    const [hasMore, setHasMore] = useState(false);
    const [indexBuilding, setIndexBuilding] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState("");
    const [selection, setSelection] = useState({});
    const requestId = useRef(0);

    const couponIds = (typeof window !== "undefined" && window.contentEggProductsBlockData?.couponModuleIds) || [];
    const moduleOptions = [
        { label: __("All modules", "content-egg"), value: "" },
        ...Object.keys(moduleLabels)
            .filter((id) => !couponIds.includes(id))
            .map((id) => ({ label: moduleLabels[id] || id, value: id })),
    ];

    const load = (offset, append) => {
        const q = query.trim();
        if (q.length < MIN_QUERY || !isSiteProductsAvailable()) {
            setItems([]);
            setHasMore(false);
            return;
        }
        const id = ++requestId.current;
        setBusy(true);
        setError("");
        apiFetch({
            path: addQueryArgs("/cegg/v1/site-products", {
                context_post_id: contextPostId,
                q,
                module_id: moduleId,
                offset,
            }),
        })
            .then((response) => {
                if (id !== requestId.current) {
                    return;
                }
                setItems((current) => (append ? [...current, ...(response?.items || [])] : response?.items || []));
                setHasMore(!!response?.has_more);
                setNextOffset(Number(response?.next_offset) || 0);
                setIndexBuilding(!!response?.index_building);
            })
            .catch((e) => {
                if (id === requestId.current) {
                    setError(e?.message || __("Search failed.", "content-egg"));
                }
            })
            .finally(() => {
                if (id === requestId.current) {
                    setBusy(false);
                }
            });
    };

    useEffect(() => {
        const timer = setTimeout(() => load(0, false), DEBOUNCE_MS);
        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [query, moduleId, contextPostId]);

    if (!isSiteProductsAvailable()) {
        return (
            <div className="cegg5-container">
                <p className="mt-3">{__("Available in Content Egg Pro", "content-egg")}</p>
            </div>
        );
    }

    const keyOf = (product) => getRefKey(product, contextPostId);
    const picked = selectedProducts(selection);
    const addSelected = () => {
        if (picked.length) {
            onAdd(picked);
            setSelection({});
        }
    };

    return (
        <div className="cegg5-container">
            <div className="row g-3 align-items-end mt-3 mb-3">
                <div className="col-12 col-md-8">
                    <SearchControl
                        label={__("Search products on this site", "content-egg")}
                        value={query}
                        onChange={setQuery}
                        placeholder={__("Product name…", "content-egg")}
                        __nextHasNoMarginBottom
                    />
                </div>
                <div className="col-12 col-md-4">
                    <SelectControl
                        label={__("Filter by Module", "content-egg")}
                        value={moduleId}
                        options={moduleOptions}
                        onChange={setModuleId}
                        __nextHasNoMarginBottom
                    />
                </div>
            </div>

            {error ? <p className="text-danger">{error}</p> : null}
            {indexBuilding ? (
                <p className="text-muted">{__("The product index is being built. Some products may not appear yet.", "content-egg")}</p>
            ) : null}
            {busy && !items.length ? <Spinner /> : null}
            {!busy && !error && !hasMore && query.trim().length >= MIN_QUERY && !items.length ? (
                <p className="text-muted">{__("No products found.", "content-egg")}</p>
            ) : null}

            {items.length > 0 ? (
                <div className="row row-cols-2 row-cols-md-4 row-cols-lg-5 row-cols-xl-6 g-3">
                    {items.map((product) => {
                        const key = keyOf(product);
                        const isBound = existingKeys.includes(key) && key !== replaceKey;
                        const isSelected = !!selection[key];
                        return (
                            <div key={key} className="col">
                                <button
                                    type="button"
                                    className="card h-100 text-start w-100 cegg-pm-bind-card"
                                    disabled={isBound}
                                    onClick={() => {
                                        if (isBound) {
                                            return;
                                        }
                                        if (singleSelect) {
                                            onAdd([product]);
                                            return;
                                        }
                                        setSelection((current) => toggleSelection(current, key, product));
                                    }}
                                    style={{
                                        position: "relative",
                                        borderColor: isSelected ? "var(--wp-admin-theme-color, #3858e9)" : undefined,
                                        boxShadow: isSelected ? "0 0 0 2px var(--wp-admin-theme-color, #3858e9)" : undefined,
                                        opacity: isBound ? 0.55 : 1,
                                        background: "#fff",
                                        padding: 0,
                                        cursor: isBound ? "not-allowed" : "pointer",
                                    }}
                                >
                                    <div className="ratio ratio-1x1" style={{ overflow: "hidden", borderBottom: "1px solid #e0e0e0" }}>
                                        {product.img ? (
                                            <img
                                                src={product.img}
                                                alt=""
                                                style={{ width: "100%", height: "100%", objectFit: "contain", display: "block" }}
                                            />
                                        ) : null}
                                    </div>
                                    <div className="card-body p-2">
                                        <div className="small text-muted mb-1">
                                            {moduleLabels[product.module_id] || product.module_id}
                                            {product.domain ? ` · ${product.domain}` : ""}
                                        </div>
                                        <div className="fw-semibold lh-sm mb-1 text-truncate" title={product.title || product.unique_id}>
                                            {product.title || product.unique_id}
                                        </div>
                                        {formatPrice(product) ? <div className="small">{formatPrice(product)}</div> : null}
                                        <div className="small text-muted mt-1 text-truncate" title={product.post_title}>
                                            {product.post_title}
                                            {STATUS_LABELS[product.post_status] ? ` · ${STATUS_LABELS[product.post_status]}` : ""}
                                        </div>
                                        {isBound ? <div className="small text-muted mt-1">{__("Already added", "content-egg")}</div> : null}
                                    </div>
                                </button>
                            </div>
                        );
                    })}
                </div>
            ) : null}

            <div style={{ display: "flex", gap: "8px", marginTop: "16px" }}>
                {hasMore ? (
                    <Button variant="secondary" isBusy={busy} disabled={busy} onClick={() => load(nextOffset, true)}>
                        {__("Load more", "content-egg")}
                    </Button>
                ) : null}
                {!singleSelect ? (
                    <Button variant="primary" disabled={!picked.length} onClick={addSelected}>
                        {picked.length
                            ? sprintf(
                                /* translators: %d: number of selected products */
                                __("Add selected (%d)", "content-egg"),
                                picked.length
                            )
                            : __("Add selected", "content-egg")}
                    </Button>
                ) : null}
            </div>
        </div>
    );
}
