// resources/js/Admin/FaceApprovals.tsx
import React, { useCallback, useEffect, useRef, useState } from "react";
import { AlertTriangle, Check, ImageOff, Loader2, RefreshCw, Search, X } from "lucide-react";
import {
    faceApprovalAPI,
    ApprovalStatus,
    FaceApproval,
    PhotoType,
} from "../api/faceApprovals";

const TABS: { key: ApprovalStatus; label: string }[] = [
    { key: "pending", label: "Needs review" },
    { key: "awaiting_id", label: "Waiting for ID" },
    { key: "approved", label: "Approved" },
    { key: "rejected", label: "Rejected" },
];

const REASONS: Record<string, string> = {
    weak_match: "The ID face is a weak match",
    low_quality: "The ID photo is unclear",
    suspiciously_identical: "The ID face is nearly identical to the registration",
    possible_duplicate: "Possible duplicate of another account",
    auto_approve_off: "Automatic approval is turned off",
};

const errorText = (e: any) =>
    e?.response?.data?.message ?? "Something went wrong. Please try again.";

const fullName = (p?: { first_name: string; last_name: string } | null) =>
    p ? `${p.first_name} ${p.last_name}` : "Unknown user";

/* Photos need the auth token, so they are fetched as blobs. */
const SecurePhoto: React.FC<{ id: number; type: PhotoType; label: string }> = ({ id, type, label }) => {
    const [url, setUrl] = useState<string | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        let alive = true;
        let created: string | null = null;
        setUrl(null);
        setFailed(false);
        faceApprovalAPI
            .photo(id, type)
            .then((res: any) => {
                if (!alive) return;
                created = URL.createObjectURL(res.data);
                setUrl(created);
            })
            .catch(() => alive && setFailed(true));
        return () => {
            alive = false;
            if (created) URL.revokeObjectURL(created);
        };
    }, [id, type]);

    return (
        <figure className="space-y-1">
            <div className="aspect-square rounded-xl bg-gray-100 border border-gray-200 flex items-center justify-center overflow-hidden">
                {url ? (
                    <img src={url} alt={label} className="w-full h-full object-contain" />
                ) : failed ? (
                    <ImageOff className="w-6 h-6 text-gray-400" />
                ) : (
                    <Loader2 className="w-6 h-6 text-gray-400 animate-spin" />
                )}
            </div>
            <figcaption className="text-xs text-center font-medium text-gray-500">{label}</figcaption>
        </figure>
    );
};

const FaceApprovals: React.FC = () => {
    const [status, setStatus] = useState<ApprovalStatus>("pending");
    const [search, setSearch] = useState("");
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [rows, setRows] = useState<FaceApproval[]>([]);
    const [counts, setCounts] = useState<Partial<Record<ApprovalStatus, number>>>({});
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const [selected, setSelected] = useState<FaceApproval | null>(null);
    const [mode, setMode] = useState<"view" | "approve" | "reject">("view");
    const [reason, setReason] = useState("");
    const [busy, setBusy] = useState(false);
    const [actionError, setActionError] = useState<string | null>(null);
    const requestRef = useRef(0);

    const load = useCallback(async () => {
        const request = ++requestRef.current;
        setLoading(true);
        setError(null);
        try {
            const res: any = await faceApprovalAPI.list({ status, search: search.trim() || undefined, page });
            if (request !== requestRef.current) return;
            setRows(res.data.data.data);
            setLastPage(res.data.data.last_page);
            setCounts(res.data.counts);
            if (page > res.data.data.last_page) setPage(res.data.data.last_page);
        } catch (e) {
            if (request === requestRef.current) setError(errorText(e));
        } finally {
            if (request === requestRef.current) setLoading(false);
        }
    }, [status, search, page]);

    useEffect(() => {
        const t = setTimeout(load, 300);
        return () => clearTimeout(t);
    }, [load]);

    const open = (row: FaceApproval) => {
        setSelected(row);
        setMode("view");
        setReason("");
        setActionError(null);
    };

    const submit = async () => {
        if (!selected) return;
        setBusy(true);
        setActionError(null);
        try {
            if (mode === "approve") await faceApprovalAPI.approve(selected.id);
            else await faceApprovalAPI.reject(selected.id, reason.trim());
            setSelected(null);
            await load();
        } catch (e) {
            setActionError(errorText(e));
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center gap-2">
                {TABS.map((tab) => (
                    <button
                        key={tab.key}
                        onClick={() => { setStatus(tab.key); setPage(1); setRows([]); }}
                        className={`px-4 py-2 rounded-xl text-sm font-semibold transition-colors ${status === tab.key ? "bg-blue-600 text-white shadow-md" : "bg-white text-gray-600 border border-gray-200 hover:bg-blue-50"}`}
                    >
                        {tab.label} ({counts[tab.key] ?? 0})
                    </button>
                ))}
                <div className="relative ml-auto">
                    <Search className="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" />
                    <input
                        value={search}
                        onChange={(e) => { setSearch(e.target.value); setPage(1); }}
                        placeholder="Search name or ID number"
                        className="pl-9 pr-3 py-2 rounded-xl border border-gray-200 text-sm w-64 max-w-full"
                    />
                </div>
                <button onClick={load} aria-label="Refresh" className="p-2 rounded-xl border border-gray-200 bg-white hover:bg-gray-50">
                    <RefreshCw className={`w-4 h-4 text-gray-600 ${loading ? "animate-spin" : ""}`} />
                </button>
            </div>

            {error && <div className="p-3 rounded-xl bg-red-50 text-red-700 text-sm">{error}</div>}

            <div className="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="bg-gray-50 text-left text-gray-500">
                        <tr>
                            <th className="px-4 py-3">Student</th>
                            <th className="px-4 py-3">ID number</th>
                            <th className="px-4 py-3">Registered</th>
                            <th className="px-4 py-3">ID match</th>
                            <th className="px-4 py-3">Note</th>
                            <th className="px-4 py-3" />
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr key={row.id} className="border-t border-gray-100">
                                <td className="px-4 py-3">
                                    <div className="font-semibold text-gray-900">{fullName(row.user)}</div>
                                    <div className="text-xs text-gray-500">{row.user?.email}</div>
                                </td>
                                <td className="px-4 py-3">{row.user?.id_no ?? "-"}</td>
                                <td className="px-4 py-3">{row.registered_at ? new Date(row.registered_at).toLocaleString() : "-"}</td>
                                <td className="px-4 py-3">{row.id_check ? row.id_check.similarity.toFixed(2) : "No ID yet"}</td>
                                <td className="px-4 py-3 text-gray-600">
                                    {row.status === "rejected"
                                        ? row.rejection_reason
                                        : row.duplicate
                                            ? REASONS.possible_duplicate
                                            : REASONS[row.id_check?.reason ?? ""] ?? "-"}
                                </td>
                                <td className="px-4 py-3 text-right">
                                    <button onClick={() => open(row)} className="px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 font-semibold hover:bg-blue-100">
                                        Review
                                    </button>
                                </td>
                            </tr>
                        ))}
                        {rows.length === 0 && (
                            <tr>
                                <td colSpan={6} className="px-4 py-10 text-center text-gray-400">
                                    {loading ? "Loading…" : "Nothing here."}
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>

            {lastPage > 1 && (
                <div className="flex items-center justify-end gap-3 text-sm">
                    <button disabled={page <= 1} onClick={() => setPage(page - 1)} className="px-3 py-1.5 rounded-lg border bg-white disabled:opacity-40">Previous</button>
                    <span className="text-gray-500">Page {page} of {lastPage}</span>
                    <button disabled={page >= lastPage} onClick={() => setPage(page + 1)} className="px-3 py-1.5 rounded-lg border bg-white disabled:opacity-40">Next</button>
                </div>
            )}

            {selected && (
                <div className="fixed inset-0 z-[60] bg-black/50 flex items-center justify-center p-4">
                    <div role="dialog" aria-modal="true" className="bg-white rounded-2xl shadow-2xl w-full max-w-3xl max-h-[90vh] overflow-y-auto p-5 space-y-4">
                        <div className="flex items-start justify-between">
                            <div>
                                <h2 className="text-lg font-extrabold text-gray-900">{fullName(selected.user)}</h2>
                                <p className="text-sm text-gray-500">ID number: {selected.user?.id_no ?? "-"}</p>
                            </div>
                            <button disabled={busy} onClick={() => setSelected(null)} aria-label="Close" className="p-1.5 rounded-lg hover:bg-gray-100">
                                <X className="w-5 h-5 text-gray-500" />
                            </button>
                        </div>

                        {selected.status === "rejected" ? (
                            <p className="text-sm text-gray-600">Rejected: {selected.rejection_reason}</p>
                        ) : (
                            <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                {selected.id_check ? (
                                    <SecurePhoto id={selected.id} type="id" label="School ID" />
                                ) : (
                                    <div className="aspect-square rounded-xl border border-dashed border-gray-300 flex items-center justify-center text-xs text-gray-400">No ID yet</div>
                                )}
                                <SecurePhoto id={selected.id} type="front" label="Front" />
                                <SecurePhoto id={selected.id} type="left" label="Left" />
                                <SecurePhoto id={selected.id} type="right" label="Right" />
                            </div>
                        )}

                        {selected.id_check && (
                            <p className="text-sm text-gray-700">
                                ID match score: <b>{selected.id_check.similarity.toFixed(2)}</b>
                                {selected.id_check.reason && ` · ${REASONS[selected.id_check.reason] ?? selected.id_check.reason}`}
                            </p>
                        )}
                        {selected.duplicate && (
                            <div className="flex gap-2 p-3 rounded-xl bg-amber-50 text-amber-800 text-sm">
                                <AlertTriangle className="w-4 h-4 mt-0.5 flex-shrink-0" />
                                <span>
                                    This face resembles {fullName(selected.duplicate.user)} ({selected.duplicate.user?.id_no ?? "no ID number"}), score {selected.duplicate.score.toFixed(2)}.
                                </span>
                            </div>
                        )}
                        {selected.status !== "rejected" && (
                            <p className="text-xs text-gray-500">Check that the name and ID number on the card match this account.</p>
                        )}

                        {mode === "reject" && (
                            <textarea
                                value={reason}
                                onChange={(e) => setReason(e.target.value)}
                                maxLength={255}
                                placeholder="Reason for rejection (the student will see this)"
                                className="w-full rounded-xl border border-gray-300 p-3 text-sm"
                            />
                        )}
                        {mode === "approve" && <p className="text-sm font-semibold text-gray-800">Approve this registration?</p>}
                        {actionError && <p className="text-sm text-red-600">{actionError}</p>}

                        {selected.status !== "rejected" && (
                            <div className="flex justify-end gap-2">
                                {mode === "view" ? (
                                    <>
                                        <button onClick={() => setMode("reject")} className="px-4 py-2 rounded-xl bg-red-50 text-red-700 font-semibold hover:bg-red-100">
                                            {selected.status === "approved" ? "Revoke" : "Reject"}
                                        </button>
                                        {selected.status !== "approved" && (
                                            <button disabled={!selected.id_check} onClick={() => setMode("approve")} className="px-4 py-2 rounded-xl bg-green-600 text-white font-semibold hover:bg-green-700 disabled:opacity-40 flex items-center gap-2">
                                                <Check className="w-4 h-4" /> Approve
                                            </button>
                                        )}
                                    </>
                                ) : (
                                    <>
                                        <button disabled={busy} onClick={() => setMode("view")} className="px-4 py-2 rounded-xl border font-semibold text-gray-600">Cancel</button>
                                        <button
                                            disabled={busy || (mode === "reject" && reason.trim().length < 3)}
                                            onClick={submit}
                                            className={`px-4 py-2 rounded-xl text-white font-semibold disabled:opacity-40 flex items-center gap-2 ${mode === "approve" ? "bg-green-600" : "bg-red-600"}`}
                                        >
                                            {busy && <Loader2 className="w-4 h-4 animate-spin" />}
                                            {mode === "approve" ? "Confirm approval" : "Confirm rejection"}
                                        </button>
                                    </>
                                )}
                            </div>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
};

export default FaceApprovals;
