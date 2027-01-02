import { useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Check,
    Lock,
    Minus,
    Plus,
    RotateCcw,
    Save,
    Trash2,
} from 'lucide-react';
import {
    Button,
    DatePicker,
    Dialog,
    FormField,
    Input,
    StatusBadge,
    Switch,
} from '@/Components/Mirage';
import { formatDecimal } from '@/lib/format';
import type { AgeBracketItem } from '@/types/rates';

export interface TrackSegmentDraft {
    localKey: string;
    id: number | null;
    name: string;
    min_age_years: number;
    max_age_years: number | null;
    alert_months_before: number;
    ends_sponsorship_at_max: boolean;
    is_fallback: boolean;
    current_rate?: AgeBracketItem['current_rate'];
    pending_rate?: AgeBracketItem['pending_rate'];
    draft_rate_total?: string;
    draft_rate_effective_from?: string;
}

interface AgeBracketTrackEditorProps {
    gender: 'male' | 'female';
    title: string;
    initialBrackets: AgeBracketItem[];
    canManage: boolean;
    activeDeductionTotal?: string;
    canManageRates?: boolean;
    canApproveRates?: boolean;
    currentUserId?: number | null;
}

function toCents(val: string): bigint {
    const trimmed = val.trim();
    if (!/^\d+(\.\d{1,2})?$/.test(trimmed)) return 0n;
    const [w, f = ''] = trimmed.split('.');
    return BigInt(w) * 100n + BigInt(f.padEnd(2, '0').slice(0, 2));
}

function fromCents(cents: bigint): string {
    const neg = cents < 0n;
    const abs = neg ? -cents : cents;
    const w = abs / 100n;
    const f = (abs % 100n).toString().padStart(2, '0');
    return `${neg ? '-' : ''}${w.toString()}.${f}`;
}

function LuxuryPrice({ amount, tone }: { amount: string; tone: 'active' | 'warning' }) {
    const formatted = formatDecimal(amount);
    const [whole, frac] = formatted.split('.');
    const wholeClass = tone === 'warning' ? 'text-status-warning' : 'text-foreground';
    const fracClass = tone === 'warning' ? 'text-status-warning/75' : 'text-muted-foreground';

    return (
        <span dir="ltr" className="inline-flex items-baseline font-numeral tabular-nums leading-none tracking-tight">
            <span className={`text-2xl font-bold ${wholeClass}`}>{whole}</span>
            {frac !== undefined && (
                <span className={`text-sm font-semibold ${fracClass}`}>.{frac}</span>
            )}
        </span>
    );
}

function stripGenderSuffix(name: string): string {
    return name
        .replace(/\s*\(\s*(ذكور|إناث)\s*\)\s*/g, ' ')
        .replace(/\s+(ذكور|إناث)\s*$/g, '')
        .replace(/\s{2,}/g, ' ')
        .trim();
}

function buildInitialDraft(gender: 'male' | 'female', items: AgeBracketItem[]): TrackSegmentDraft[] {
    if (items.length === 0) {
        return [
            {
                localKey: `fallback-${gender}`,
                id: null,
                name: gender === 'male' ? 'الفئة العليا (ذكور)' : 'الفئة العليا (إناث)',
                min_age_years: 0,
                max_age_years: null,
                alert_months_before: 3,
                ends_sponsorship_at_max: false,
                is_fallback: true,
                current_rate: null,
                pending_rate: null,
                draft_rate_total: '',
                draft_rate_effective_from: '',
            },
        ];
    }

    const sorted = [...items].sort((a, b) => {
        if (a.is_fallback !== b.is_fallback) {
            return a.is_fallback ? 1 : -1;
        }
        if (a.min_age_years !== b.min_age_years) {
            return a.min_age_years - b.min_age_years;
        }
        return a.id - b.id;
    });

    return sorted.map((b, idx) => ({
        localKey: `db-${b.id}`,
        id: b.id,
        name: b.name,
        min_age_years: b.min_age_years,
        max_age_years: idx === sorted.length - 1 && b.is_fallback ? null : b.max_age_years,
        alert_months_before: b.alert_months_before,
        ends_sponsorship_at_max: b.ends_sponsorship_at_max,
        is_fallback: Boolean(b.is_fallback),
        current_rate: b.current_rate ?? null,
        pending_rate: b.pending_rate ?? null,
        draft_rate_total: '',
        draft_rate_effective_from: '',
    }));
}

function snapshotKey(segments: TrackSegmentDraft[]): string {
    return JSON.stringify(
        segments.map((s) => ({
            id: s.id,
            name: s.name.trim(),
            min: s.min_age_years,
            max: s.max_age_years,
            alert: s.alert_months_before,
            ends: s.ends_sponsorship_at_max,
            fallback: s.is_fallback,
            rateTotal: (s.draft_rate_total ?? '').trim(),
            rateFrom: s.draft_rate_effective_from ?? '',
        })),
    );
}

function computeScaleMax(segments: TrackSegmentDraft[]): number {
    const lastNonFallback = [...segments].reverse().find((s) => !s.is_fallback && s.max_age_years !== null);
    const base = lastNonFallback?.max_age_years ?? 18;
    return Math.max(24, Math.ceil((base + 8) / 5) * 5);
}

export function AgeBracketTrackEditor({
    gender,
    title,
    initialBrackets,
    canManage,
    activeDeductionTotal = '0.00',
    canManageRates = false,
    canApproveRates = false,
    currentUserId = null,
}: AgeBracketTrackEditorProps) {
    const [segments, setSegments] = useState<TrackSegmentDraft[]>(() => buildInitialDraft(gender, initialBrackets));
    const [saving, setSaving] = useState(false);
    const [approvingRateId, setApprovingRateId] = useState<number | null>(null);
    const [splitMenuIndex, setSplitMenuIndex] = useState<number | null>(null);

    const [dragState, setDragState] = useState<{
        dividerIndex: number;
        visualAge: number;
        snappedAge: number;
        lockedScaleMax: number;
    } | null>(null);

    const [draftDialogIndex, setDraftDialogIndex] = useState<number | null>(null);
    const [draftName, setDraftName] = useState('');
    const [draftAlertMonths, setDraftAlertMonths] = useState('3');
    const [draftEndsAtMax, setDraftEndsAtMax] = useState(false);
    const [draftRateTotal, setDraftRateTotal] = useState('');
    const [draftRateEffectiveFrom, setDraftRateEffectiveFrom] = useState('');

    const trackRef = useRef<HTMLDivElement | null>(null);
    const rafRef = useRef<number | null>(null);
    const dragMetaRef = useRef<{
        dividerIndex: number;
        startX: number;
        initialAge: number;
        minAllowed: number;
        maxAllowed: number;
        lockedScaleMax: number;
    } | null>(null);
    const counterRef = useRef(1);

    const serverSnapshot = useMemo(
        () => snapshotKey(buildInitialDraft(gender, initialBrackets)),
        [gender, initialBrackets],
    );

    useEffect(() => {
        setSegments(buildInitialDraft(gender, initialBrackets));
        setSplitMenuIndex(null);
    }, [serverSnapshot]); // eslint-disable-line react-hooks/exhaustive-deps

    const isDirty = snapshotKey(segments) !== serverSnapshot;
    const isDragging = dragState !== null;

    const idleScaleMax = useMemo(() => computeScaleMax(segments), [segments]);
    const activeScaleMax = dragState ? dragState.lockedScaleMax : idleScaleMax;

    const toPct = (age: number, scale: number = activeScaleMax): number => {
        return Math.max(0, Math.min(100, (age / scale) * 100));
    };

    const getVisualBoundaryAge = (idx: number, seg: TrackSegmentDraft): number => {
        if (dragState && dragState.dividerIndex === idx) {
            return dragState.visualAge;
        }
        return seg.max_age_years ?? activeScaleMax;
    };

    const getVisualStartAge = (idx: number, seg: TrackSegmentDraft): number => {
        if (idx === 0) return 0;
        if (dragState && dragState.dividerIndex === idx - 1) {
            return dragState.visualAge;
        }
        return seg.min_age_years;
    };

    const shiftBoundary = (dividerIndex: number, targetLeftMax: number) => {
        setSegments((prev) => {
            const left = prev[dividerIndex];
            const right = prev[dividerIndex + 1];
            if (!left || !right) return prev;

            const minAllowed = left.min_age_years;
            const maxAllowed = right.is_fallback || right.max_age_years === null
                ? 100
                : right.max_age_years - 1;

            const clamped = Math.max(minAllowed, Math.min(maxAllowed, Math.round(targetLeftMax)));
            if (clamped === left.max_age_years) return prev;

            const next = [...prev];
            next[dividerIndex] = { ...left, max_age_years: clamped };
            next[dividerIndex + 1] = { ...right, min_age_years: clamped + 1 };
            return next;
        });
    };

    useEffect(() => {
        if (!isDragging) return;

        const handlePointerMove = (e: PointerEvent) => {
            const meta = dragMetaRef.current;
            const trackEl = trackRef.current;
            if (!meta || !trackEl) return;

            if (rafRef.current !== null) {
                cancelAnimationFrame(rafRef.current);
            }

            rafRef.current = requestAnimationFrame(() => {
                const rect = trackEl.getBoundingClientRect();
                if (rect.width <= 0) return;

                // RTL: dragging left (negative deltaX) increases age; dragging right decreases age.
                const deltaPx = meta.startX - e.clientX;
                const rawAge = meta.initialAge + (deltaPx / rect.width) * meta.lockedScaleMax;
                const clampedVisual = Math.max(
                    meta.minAllowed,
                    Math.min(Math.min(meta.maxAllowed, meta.lockedScaleMax - 1), rawAge),
                );
                const snapped = Math.max(meta.minAllowed, Math.min(meta.maxAllowed, Math.round(clampedVisual)));

                setDragState({
                    dividerIndex: meta.dividerIndex,
                    visualAge: clampedVisual,
                    snappedAge: snapped,
                    lockedScaleMax: meta.lockedScaleMax,
                });
            });
        };

        const handlePointerUp = () => {
            if (rafRef.current !== null) {
                cancelAnimationFrame(rafRef.current);
                rafRef.current = null;
            }
            const meta = dragMetaRef.current;
            setDragState((current) => {
                if (meta && current) {
                    shiftBoundary(meta.dividerIndex, current.snappedAge);
                }
                return null;
            });
            dragMetaRef.current = null;
        };

        window.addEventListener('pointermove', handlePointerMove);
        window.addEventListener('pointerup', handlePointerUp);
        window.addEventListener('pointercancel', handlePointerUp);

        return () => {
            if (rafRef.current !== null) {
                cancelAnimationFrame(rafRef.current);
                rafRef.current = null;
            }
            window.removeEventListener('pointermove', handlePointerMove);
            window.removeEventListener('pointerup', handlePointerUp);
            window.removeEventListener('pointercancel', handlePointerUp);
        };
    }, [isDragging]);

    const startDrag = (dividerIndex: number, e: React.PointerEvent<HTMLButtonElement>) => {
        if (!canManage) return;
        const left = segments[dividerIndex];
        const right = segments[dividerIndex + 1];
        if (!left || !right || left.max_age_years === null) return;

        e.preventDefault();
        setSplitMenuIndex(null);

        const minAllowed = left.min_age_years;
        const maxAllowed = right.is_fallback || right.max_age_years === null
            ? 100
            : right.max_age_years - 1;
        const lockedScaleMax = idleScaleMax;

        dragMetaRef.current = {
            dividerIndex,
            startX: e.clientX,
            initialAge: left.max_age_years,
            minAllowed,
            maxAllowed,
            lockedScaleMax,
        };

        setDragState({
            dividerIndex,
            visualAge: left.max_age_years,
            snappedAge: left.max_age_years,
            lockedScaleMax,
        });
    };

    /**
     * Split on the RIGHT side of boundary `dividerIndex`:
     * The new bracket sits inside `segments[dividerIndex]`, so the boundary age (e.g. 9)
     * becomes the new bracket's UPPER bound (e.g. 0–4, [5–9], 10+).
     */
    const insertFromRight = (dividerIndex: number) => {
        if (!canManage) return;
        setSplitMenuIndex(null);
        setSegments((prev) => {
            const rightSeg = prev[dividerIndex];
            if (!rightSeg || rightSeg.is_fallback || rightSeg.max_age_years === null) return prev;
            if (rightSeg.max_age_years <= rightSeg.min_age_years) return prev;

            const mid = Math.floor((rightSeg.min_age_years + rightSeg.max_age_years) / 2);
            const updatedRight: TrackSegmentDraft = {
                ...rightSeg,
                max_age_years: mid,
            };
            const newSeg: TrackSegmentDraft = {
                localKey: `new-${gender}-${counterRef.current++}`,
                id: null,
                name: 'فئة جديدة',
                min_age_years: mid + 1,
                max_age_years: rightSeg.max_age_years,
                alert_months_before: 3,
                ends_sponsorship_at_max: false,
                is_fallback: false,
                draft_rate_total: '',
                draft_rate_effective_from: '',
            };
            const next = [...prev];
            next.splice(dividerIndex, 1, updatedRight, newSeg);
            return next;
        });
    };

    /**
     * Split on the LEFT side of boundary `dividerIndex`:
     * The new bracket starts immediately after boundary `segments[dividerIndex].max_age_years`
     * (e.g. after 9 -> [10–14], 15+), pushing the left neighbor forward.
     */
    const insertFromLeft = (dividerIndex: number) => {
        if (!canManage) return;
        setSplitMenuIndex(null);
        setSegments((prev) => {
            const leftNeighbor = prev[dividerIndex + 1];
            if (!leftNeighbor) return prev;

            if (leftNeighbor.is_fallback) {
                const start = leftNeighbor.min_age_years;
                const splitEnd = Math.min(100, start + 5);
                const newSeg: TrackSegmentDraft = {
                    localKey: `new-${gender}-${counterRef.current++}`,
                    id: null,
                    name: 'فئة جديدة',
                    min_age_years: start,
                    max_age_years: splitEnd,
                    alert_months_before: 3,
                    ends_sponsorship_at_max: false,
                    is_fallback: false,
                    draft_rate_total: '',
                    draft_rate_effective_from: '',
                };
                const updatedFallback: TrackSegmentDraft = {
                    ...leftNeighbor,
                    min_age_years: splitEnd + 1,
                    max_age_years: null,
                };
                const next = [...prev];
                next.splice(dividerIndex + 1, 1, newSeg, updatedFallback);
                return next;
            }

            if (leftNeighbor.max_age_years === null || leftNeighbor.max_age_years <= leftNeighbor.min_age_years) {
                return prev;
            }

            const mid = Math.floor((leftNeighbor.min_age_years + leftNeighbor.max_age_years) / 2);
            const newSeg: TrackSegmentDraft = {
                localKey: `new-${gender}-${counterRef.current++}`,
                id: null,
                name: 'فئة جديدة',
                min_age_years: leftNeighbor.min_age_years,
                max_age_years: mid,
                alert_months_before: 3,
                ends_sponsorship_at_max: false,
                is_fallback: false,
                draft_rate_total: '',
                draft_rate_effective_from: '',
            };
            const updatedNeighbor: TrackSegmentDraft = {
                ...leftNeighbor,
                min_age_years: mid + 1,
            };
            const next = [...prev];
            next.splice(dividerIndex + 1, 1, newSeg, updatedNeighbor);
            return next;
        });
    };

    const insertBeforeFallback = () => {
        const lastDivider = segments.length - 2;
        if (lastDivider >= 0) {
            insertFromLeft(lastDivider);
            return;
        }
        // Only fallback exists (0 -> ∞)
        setSegments((prev) => {
            const fb = prev[0];
            if (!fb) return prev;
            return [
                {
                    localKey: `new-${gender}-${counterRef.current++}`,
                    id: null,
                    name: 'فئة جديدة',
                    min_age_years: 0,
                    max_age_years: 5,
                    alert_months_before: 3,
                    ends_sponsorship_at_max: false,
                    is_fallback: false,
                    draft_rate_total: '',
                    draft_rate_effective_from: '',
                },
                {
                    ...fb,
                    min_age_years: 6,
                    max_age_years: null,
                },
            ];
        });
    };

    const removeSegment = (index: number) => {
        setSegments((prev) => {
            const target = prev[index];
            if (!target || target.is_fallback) return prev;

            const next = [...prev];
            if (index > 0) {
                const left = next[index - 1];
                next[index - 1] = {
                    ...left,
                    max_age_years: target.max_age_years,
                };
            } else if (index + 1 < next.length) {
                const right = next[index + 1];
                next[index + 1] = {
                    ...right,
                    min_age_years: target.min_age_years,
                };
            }
            next.splice(index, 1);
            return next;
        });
        setDraftDialogIndex(null);
    };

    const openSegmentDialog = (seg: TrackSegmentDraft, idx: number) => {
        if (!canManage) return;
        setSplitMenuIndex(null);
        setDraftDialogIndex(idx);
        setDraftName(seg.name);
        setDraftAlertMonths(String(seg.alert_months_before));
        setDraftEndsAtMax(seg.ends_sponsorship_at_max);
        setDraftRateTotal(seg.draft_rate_total ?? '');
        setDraftRateEffectiveFrom(seg.draft_rate_effective_from || new Date().toISOString().slice(0, 10));
    };

    const saveDraftDialog = () => {
        if (draftDialogIndex === null) return;
        const trimmedName = draftName.trim();
        if (trimmedName === '') return;

        setSegments((prev) =>
            prev.map((seg, idx) =>
                idx === draftDialogIndex
                    ? {
                          ...seg,
                          name: trimmedName,
                          alert_months_before: Math.max(0, Math.min(36, Number(draftAlertMonths) || 0)),
                          ends_sponsorship_at_max: draftEndsAtMax,
                          draft_rate_total: draftRateTotal.trim(),
                          draft_rate_effective_from: draftRateTotal.trim() !== '' ? draftRateEffectiveFrom : '',
                      }
                    : seg,
            ),
        );
        setDraftDialogIndex(null);
    };

    const handleSaveTrack = () => {
        setSaving(true);
        router.post(
            `/age-brackets/tracks/${gender}`,
            {
                segments: segments.map((s) => {
                    const payload: Record<string, string | number | boolean | null> = {
                        id: s.id,
                        name: s.name.trim(),
                        min_age_years: s.min_age_years,
                        max_age_years: s.is_fallback ? null : s.max_age_years,
                        alert_months_before: s.alert_months_before,
                        ends_sponsorship_at_max: s.ends_sponsorship_at_max,
                        is_fallback: s.is_fallback,
                    };
                    if (canManageRates && (s.draft_rate_total ?? '').trim() !== '') {
                        payload.rate_total_amount = (s.draft_rate_total ?? '').trim();
                        payload.rate_effective_from = s.draft_rate_effective_from || new Date().toISOString().slice(0, 10);
                    }
                    return payload;
                }),
            },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
            },
        );
    };

    const handleReset = () => {
        setSplitMenuIndex(null);
        setSegments(buildInitialDraft(gender, initialBrackets));
    };

    const handleApprovePendingRate = (rateId: number) => {
        setApprovingRateId(rateId);
        router.post(
            `/sponsorship-rates/${rateId}/approve`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setApprovingRateId(null),
            },
        );
    };

    const canApprovePending = (seg: TrackSegmentDraft): boolean => {
        const pending = seg.pending_rate;
        if (!pending || !canApproveRates || currentUserId === null) return false;
        return pending.created_by !== currentUserId && pending.last_modified_by !== currentUserId;
    };

    const hasApprovablePending = segments.some((s) => canApprovePending(s));

    const rulerTicks = useMemo(() => {
        const step = activeScaleMax <= 30 ? 3 : 5;
        const ticks: number[] = [];
        for (let t = 0; t <= activeScaleMax; t += step) {
            ticks.push(t);
        }
        return ticks;
    }, [activeScaleMax]);

    const deductionCents = toCents(activeDeductionTotal);
    const rateTotalCents = toCents(draftRateTotal);
    const computedOrphanCents = rateTotalCents - deductionCents;

    const activeDraftSeg = draftDialogIndex !== null ? segments[draftDialogIndex] : null;
    const nodeTone = gender === 'male'
        ? {
              ring: 'border-primary text-primary',
              tint: 'bg-primary/15',
              bar: 'bg-primary',
              stem: 'bg-primary/45',
              topBorder: 'border-t-primary',
              activeGlow: 'ring-4 ring-primary/20',
          }
        : {
              ring: 'border-status-warning text-status-warning',
              tint: 'bg-status-warning/15',
              bar: 'bg-status-warning',
              stem: 'bg-status-warning/45',
              topBorder: 'border-t-status-warning',
              activeGlow: 'ring-4 ring-status-warning/20',
          };

    const easeClass = isDragging ? 'transition-none' : 'transition-all duration-200 ease-out';

    return (
        <section className="theme-card overflow-visible">
            {/* Editorial Timeline Header */}
            <div className="px-6 py-4 border-b border-border flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div className="flex items-center gap-2.5">
                        <h2 className="text-base font-bold text-foreground">{title}</h2>
                        <span className="font-numeral text-xs border border-border px-2 py-0.5 text-muted-foreground">
                            {segments.length} فئات
                        </span>
                        {isDirty && <StatusBadge tone="warning" label="تغييرات غير محفوظة" />}
                    </div>
                    <p className="text-xs text-muted-foreground mt-0.5">
                        اسحب أي دائرة لتعديل الحد، أو استخدم زر الإضافة أسفل الدائرة للفتح من اليمين أو اليسار
                    </p>
                </div>

                {canManage && (
                    <div className="flex flex-wrap items-center gap-2">
                        <Button type="button" variant="outline" size="sm" onClick={insertBeforeFallback}>
                            <Plus className="h-4 w-4" />
                            إضافة فئة
                        </Button>
                        {isDirty && (
                            <Button type="button" variant="outline" size="sm" onClick={handleReset} disabled={saving}>
                                <RotateCcw className="h-4 w-4" />
                                تراجع
                            </Button>
                        )}
                        <Button
                            type="button"
                            variant={isDirty ? 'primary' : 'secondary'}
                            size="sm"
                            disabled={!isDirty || saving}
                            onClick={handleSaveTrack}
                        >
                            <Save className="h-4 w-4" />
                            {saving ? 'جارٍ الحفظ...' : 'حفظ الخط'}
                        </Button>
                    </div>
                )}
            </div>

            {/* Smooth Absolute-Positioned RTL Timeline */}
            <div className="overflow-x-auto">
                <div className="px-10 py-8 min-w-[760px]" dir="rtl">
                    <div ref={trackRef} className="relative select-none">
                        {/* Open Editorial Labels above axis: optional Approve action + Name + Prominent Price */}
                        <div className={`relative ${hasApprovablePending ? 'h-[118px]' : 'h-[88px]'} mb-1`}>
                            {segments.map((seg, idx) => {
                                const startAge = getVisualStartAge(idx, seg);
                                const endAge = seg.is_fallback
                                    ? activeScaleMax
                                    : getVisualBoundaryAge(idx, seg);
                                const rightPct = toPct(startAge);
                                const widthPct = Math.max(8, toPct(endAge) - rightPct);
                                const cleanName = stripGenderSuffix(seg.name) || seg.name;
                                const queuedRate = (seg.draft_rate_total ?? '').trim();
                                const showApprove = canApprovePending(seg) && seg.pending_rate;

                                return (
                                    <div
                                        key={seg.localKey}
                                        style={{ right: `${rightPct}%`, width: `${widthPct}%` }}
                                        className={`absolute bottom-0 px-1 flex flex-col items-center ${easeClass}`}
                                    >
                                        {showApprove && seg.pending_rate && (
                                            <button
                                                type="button"
                                                disabled={approvingRateId === seg.pending_rate.id}
                                                onClick={(e) => {
                                                    e.stopPropagation();
                                                    handleApprovePendingRate(seg.pending_rate!.id);
                                                }}
                                                className="mb-1 inline-flex items-center gap-1 border border-status-active bg-status-active text-primary-foreground px-2.5 py-0.5 text-[11px] font-bold hover:opacity-90 disabled:opacity-50 transition-opacity whitespace-nowrap cursor-pointer"
                                            >
                                                <Check className="h-3 w-3 stroke-[2.5]" />
                                                {approvingRateId === seg.pending_rate.id ? 'جارٍ الاعتماد...' : 'اعتماد السعر'}
                                            </button>
                                        )}

                                        <button
                                            type="button"
                                            onClick={() => openSegmentDialog(seg, idx)}
                                            className={`flex flex-col items-center text-center px-2 py-1 transition-colors ${
                                                canManage ? 'hover:bg-secondary/20 cursor-pointer' : 'cursor-default'
                                            }`}
                                        >
                                            <span className="inline-flex items-center gap-1 text-xs font-semibold text-muted-foreground whitespace-nowrap">
                                                {seg.is_fallback && (
                                                    <Lock className="h-3 w-3 shrink-0 text-muted-foreground" />
                                                )}
                                                <span>{cleanName}</span>
                                            </span>

                                            <div className="mt-1 flex items-baseline justify-center gap-1.5 whitespace-nowrap">
                                                {queuedRate !== '' ? (
                                                    <LuxuryPrice amount={queuedRate} tone="warning" />
                                                ) : seg.current_rate ? (
                                                    <LuxuryPrice amount={seg.current_rate.total_amount} tone="active" />
                                                ) : seg.pending_rate ? (
                                                    <LuxuryPrice amount={seg.pending_rate.total_amount} tone="warning" />
                                                ) : (
                                                    <span className="font-numeral text-xl font-bold text-muted-foreground/45 leading-none">
                                                        —
                                                    </span>
                                                )}
                                                {seg.pending_rate && seg.current_rate && queuedRate === '' && (
                                                    <span className="text-[10px] font-semibold text-status-warning">
                                                        مسودة
                                                    </span>
                                                )}
                                            </div>
                                        </button>

                                        {/* Clean vertical hairline stem connecting directly to axis */}
                                        <span
                                            aria-hidden="true"
                                            className={`w-[2px] h-5 ${
                                                seg.is_fallback
                                                    ? 'border-r-2 border-dashed border-muted-foreground/50 bg-transparent'
                                                    : nodeTone.stem
                                            }`}
                                        />
                                    </div>
                                );
                            })}
                        </div>

                        {/* Horizontal Timeline Axis */}
                        <div className="relative h-12">
                            <span
                                aria-hidden="true"
                                className="absolute inset-x-0 top-1/2 -translate-y-1/2 h-[2px] bg-border"
                            />

                            {segments.map((seg, idx) => {
                                const startAge = getVisualStartAge(idx, seg);
                                const endAge = seg.is_fallback
                                    ? activeScaleMax
                                    : getVisualBoundaryAge(idx, seg);
                                const rightPct = toPct(startAge);
                                const widthPct = Math.max(0, toPct(endAge) - rightPct);

                                return (
                                    <span
                                        key={`bar-${seg.localKey}`}
                                        aria-hidden="true"
                                        style={{ right: `${rightPct}%`, width: `${widthPct}%` }}
                                        className={`absolute top-1/2 -translate-y-1/2 ${easeClass} ${
                                            seg.is_fallback
                                                ? 'border-t-2 border-dashed border-muted-foreground/60 h-0'
                                                : `h-[3px] ${nodeTone.bar}`
                                        }`}
                                    />
                                );
                            })}

                            {/* Start Node (0) on far right */}
                            <span
                                aria-label="بداية المسار: 0"
                                style={{ right: '0%' }}
                                className={`absolute top-1/2 -translate-y-1/2 translate-x-1/2 z-20 h-9 w-9 rounded-full border-2 bg-background overflow-hidden flex items-center justify-center font-numeral text-xs font-bold shadow-xs ${nodeTone.ring}`}
                            >
                                <span aria-hidden="true" className={`absolute inset-0 ${nodeTone.tint}`} />
                                <span className="relative z-10 leading-none">0</span>
                            </span>

                            {/* End Node (∞) on far left */}
                            <span
                                aria-label="نهاية المسار: مستمر"
                                style={{ right: '100%' }}
                                className="absolute top-1/2 -translate-y-1/2 translate-x-1/2 z-20 h-9 w-9 rounded-full border-2 border-dashed border-muted-foreground/70 bg-background flex items-center justify-center font-numeral text-sm font-bold text-muted-foreground shadow-xs"
                            >
                                ∞
                            </span>

                            {/* Smooth Draggable Boundary Nodes */}
                            {segments.slice(0, -1).map((seg, idx) => {
                                const visualAge = getVisualBoundaryAge(idx, seg);
                                const rightPct = toPct(visualAge);
                                const isActiveDrag = dragState?.dividerIndex === idx;
                                const shownAge = isActiveDrag ? dragState.snappedAge : (seg.max_age_years ?? 0);

                                return (
                                    <div
                                        key={`node-${seg.localKey}`}
                                        style={{ right: `${rightPct}%` }}
                                        className={`absolute top-1/2 -translate-y-1/2 translate-x-1/2 z-30 ${easeClass}`}
                                    >
                                        <button
                                            type="button"
                                            aria-label={`سحب الحد الفاصل ${shownAge}`}
                                            title="اسحب يميناً أو يساراً لتعديل الحد الفاصل"
                                            onPointerDown={(e) => startDrag(idx, e)}
                                            className={`relative h-10 w-10 rounded-full border-2 bg-background overflow-hidden flex items-center justify-center font-numeral text-xs font-bold shadow-xs ${
                                                nodeTone.ring
                                            } ${
                                                canManage ? 'cursor-ew-resize hover:scale-105' : 'cursor-default'
                                            } ${
                                                isActiveDrag ? `scale-110 ${nodeTone.activeGlow}` : ''
                                            }`}
                                        >
                                            <span aria-hidden="true" className={`absolute inset-0 ${nodeTone.tint}`} />
                                            <span className="relative z-10 leading-none">{shownAge}</span>
                                        </button>
                                    </div>
                                );
                            })}
                        </div>

                        {/* Actual Age Range Labels directly BELOW each segment on the timeline */}
                        <div className="relative h-7 mt-1.5">
                            {segments.map((seg, idx) => {
                                const startAge = getVisualStartAge(idx, seg);
                                const endAge = seg.is_fallback
                                    ? activeScaleMax
                                    : getVisualBoundaryAge(idx, seg);
                                const rightPct = toPct(startAge);
                                const widthPct = Math.max(8, toPct(endAge) - rightPct);

                                let minVal = seg.min_age_years;
                                let maxVal = seg.max_age_years;
                                if (dragState) {
                                    if (dragState.dividerIndex === idx) {
                                        maxVal = dragState.snappedAge;
                                    }
                                    if (dragState.dividerIndex === idx - 1) {
                                        minVal = dragState.snappedAge + 1;
                                    }
                                }

                                return (
                                    <div
                                        key={`range-${seg.localKey}`}
                                        style={{ right: `${rightPct}%`, width: `${widthPct}%` }}
                                        className={`absolute top-0 flex items-center justify-center ${easeClass}`}
                                    >
                                        {seg.is_fallback || maxVal === null ? (
                                            <span className="inline-flex items-baseline gap-1.5 whitespace-nowrap">
                                                <span className="font-numeral text-sm font-bold text-foreground tabular-nums">
                                                    {minVal}+
                                                </span>
                                                <span className="text-xs font-medium text-muted-foreground">
                                                    سنة فأكثر
                                                </span>
                                            </span>
                                        ) : (
                                            <span className="inline-flex items-baseline gap-1 whitespace-nowrap">
                                                <span className="text-xs font-medium text-muted-foreground">من</span>
                                                <span className="font-numeral text-sm font-bold text-foreground tabular-nums">
                                                    {minVal}
                                                </span>
                                                <span className="text-xs font-medium text-muted-foreground">إلى</span>
                                                <span className="font-numeral text-sm font-bold text-foreground tabular-nums">
                                                    {maxVal}
                                                </span>
                                                <span className="text-xs font-medium text-muted-foreground">
                                                    {maxVal >= 3 && maxVal <= 10 ? 'سنوات' : 'سنة'}
                                                </span>
                                            </span>
                                        )}
                                    </div>
                                );
                            })}
                        </div>

                        {/* Controls underneath each movable boundary node: (+1 / split menu / -1) */}
                        {canManage && (
                            <div className="relative h-9 mt-1">
                                {segments.slice(0, -1).map((seg, idx) => {
                                    const visualAge = getVisualBoundaryAge(idx, seg);
                                    const rightPct = toPct(visualAge);
                                    const rightSeg = segments[idx];
                                    const leftNeighbor = segments[idx + 1];
                                    const canSplitRight = !rightSeg.is_fallback && rightSeg.max_age_years !== null && rightSeg.max_age_years > rightSeg.min_age_years;
                                    const canSplitLeft = Boolean(leftNeighbor && (leftNeighbor.is_fallback || (leftNeighbor.max_age_years !== null && leftNeighbor.max_age_years > leftNeighbor.min_age_years)));
                                    const menuOpen = splitMenuIndex === idx;

                                    return (
                                        <div
                                            key={`ctrl-${seg.localKey}`}
                                            style={{ right: `${rightPct}%` }}
                                            className={`absolute top-0 translate-x-1/2 z-40 flex flex-col items-center ${easeClass}`}
                                        >
                                            <div className="flex items-center border border-border bg-background">
                                                <button
                                                    type="button"
                                                    aria-label={`زيادة الحد الأقصى لـ ${stripGenderSuffix(seg.name)}`}
                                                    title="زيادة سنة"
                                                    onClick={() => shiftBoundary(idx, (seg.max_age_years ?? 0) + 1)}
                                                    className="h-6 w-6 flex items-center justify-center text-muted-foreground hover:text-foreground hover:bg-secondary/30 transition-colors"
                                                >
                                                    <Plus className="h-3 w-3" />
                                                </button>
                                                <span className="h-4 w-px bg-border" />
                                                <button
                                                    type="button"
                                                    aria-label={`إدراج فئة جديدة عند ${seg.max_age_years}`}
                                                    title="فتح فئة جديدة من اليمين أو اليسار"
                                                    onClick={() => setSplitMenuIndex(menuOpen ? null : idx)}
                                                    className={`h-6 px-2 text-[10px] font-bold transition-colors ${
                                                        menuOpen
                                                            ? 'bg-primary text-primary-foreground'
                                                            : 'text-foreground hover:bg-secondary/30'
                                                    }`}
                                                >
                                                    تقسيم
                                                </button>
                                                <span className="h-4 w-px bg-border" />
                                                <button
                                                    type="button"
                                                    aria-label={`إنقاص الحد الأقصى لـ ${stripGenderSuffix(seg.name)}`}
                                                    title="إنقاص سنة"
                                                    onClick={() => shiftBoundary(idx, (seg.max_age_years ?? 0) - 1)}
                                                    className="h-6 w-6 flex items-center justify-center text-muted-foreground hover:text-foreground hover:bg-secondary/30 transition-colors"
                                                >
                                                    <Minus className="h-3 w-3" />
                                                </button>
                                            </div>

                                            {menuOpen && (
                                                <div className="mt-1.5 border border-border bg-background shadow-md min-w-[168px] py-1 z-50">
                                                    <button
                                                        type="button"
                                                        disabled={!canSplitRight}
                                                        onClick={() => insertFromRight(idx)}
                                                        className="w-full px-3 py-1.5 text-xs font-semibold text-foreground hover:bg-secondary/30 disabled:opacity-40 disabled:cursor-not-allowed flex items-center justify-between gap-2"
                                                    >
                                                        <span>فتح من اليمين</span>
                                                        <ArrowRight className="h-3.5 w-3.5 text-muted-foreground" />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        disabled={!canSplitLeft}
                                                        onClick={() => insertFromLeft(idx)}
                                                        className="w-full px-3 py-1.5 text-xs font-semibold text-foreground hover:bg-secondary/30 disabled:opacity-40 disabled:cursor-not-allowed flex items-center justify-between gap-2 border-t border-border/50"
                                                    >
                                                        <span>فتح من اليسار</span>
                                                        <ArrowLeft className="h-3.5 w-3.5 text-muted-foreground" />
                                                    </button>
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        )}

                        {/* Quiet RTL Ruler */}
                        <div className="relative h-5 mt-3 border-t border-border/60">
                            {rulerTicks.map((tick) => (
                                <div
                                    key={tick}
                                    style={{ right: `${toPct(tick)}%` }}
                                    className={`absolute top-0 translate-x-1/2 flex flex-col items-center ${easeClass}`}
                                >
                                    <span className="h-1.5 w-px bg-border" />
                                    <span className="text-[10px] font-numeral text-muted-foreground leading-none mt-1">
                                        {tick}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            </div>

            <Dialog
                open={draftDialogIndex !== null}
                onClose={() => setDraftDialogIndex(null)}
                title={activeDraftSeg?.is_fallback ? 'تعديل الفئة العليا المحمية' : 'تعديل بيانات الفئة وتسعيرتها'}
                footer={
                    <div className="flex items-center justify-between gap-3 w-full">
                        {activeDraftSeg && !activeDraftSeg.is_fallback ? (
                            <Button
                                type="button"
                                variant="destructive"
                                size="sm"
                                onClick={() => removeSegment(draftDialogIndex!)}
                            >
                                <Trash2 className="h-4 w-4" />
                                حذف الشريحة
                            </Button>
                        ) : (
                            <span />
                        )}
                        <div className="flex items-center gap-2">
                            <Button type="button" variant="outline" onClick={() => setDraftDialogIndex(null)}>
                                إلغاء
                            </Button>
                            <Button type="button" variant="primary" onClick={saveDraftDialog}>
                                تطبيق
                            </Button>
                        </div>
                    </div>
                }
            >
                {activeDraftSeg && (
                    <div className="space-y-4">
                        <FormField label="اسم الفئة" required>
                            <Input value={draftName} onChange={(e) => setDraftName(e.target.value)} />
                        </FormField>
                        <div className="grid grid-cols-2 gap-3 p-3 border border-border bg-secondary/15 text-sm">
                            <div>
                                <p className="text-[11px] text-muted-foreground">المدى العمري</p>
                                <p className="font-numeral font-bold text-foreground mt-0.5">
                                    {activeDraftSeg.is_fallback
                                        ? `${activeDraftSeg.min_age_years}+ سنة`
                                        : `${activeDraftSeg.min_age_years} – ${activeDraftSeg.max_age_years} سنة`}
                                </p>
                            </div>
                            <FormField label="التنبيه المسبق (أشهر)">
                                <Input
                                    type="number"
                                    min={0}
                                    max={36}
                                    className="font-numeral"
                                    value={draftAlertMonths}
                                    onChange={(e) => setDraftAlertMonths(e.target.value)}
                                />
                            </FormField>
                        </div>
                        <FormField label="إنهاء الكفالة عند بلوغ الحد الأقصى">
                            <div className="pt-1">
                                <Switch
                                    checked={draftEndsAtMax}
                                    onChange={setDraftEndsAtMax}
                                    label={draftEndsAtMax ? 'نعم' : 'لا'}
                                />
                            </div>
                        </FormField>

                        {canManageRates && (
                            <div className="pt-4 border-t border-border space-y-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <p className="text-xs font-bold text-foreground">
                                        {activeDraftSeg.current_rate ? 'إصدار تسعيرة جديدة (اختياري)' : 'تسعيرة الفئة (اختياري)'}
                                    </p>
                                    {activeDraftSeg.current_rate && (
                                        <span className="text-[11px] text-muted-foreground">
                                            الحالي:{' '}
                                            <span dir="ltr" className="font-numeral font-bold text-foreground">
                                                {formatDecimal(activeDraftSeg.current_rate.total_amount)}
                                            </span>
                                        </span>
                                    )}
                                </div>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <FormField label="إجمالي الكفالة">
                                        <Input
                                            type="number"
                                            step="0.01"
                                            min={0.01}
                                            dir="ltr"
                                            className="font-numeral"
                                            placeholder="0.00"
                                            value={draftRateTotal}
                                            onChange={(e) => setDraftRateTotal(e.target.value)}
                                        />
                                    </FormField>
                                    <FormField label="تاريخ بدء السريان">
                                        <DatePicker
                                            value={draftRateEffectiveFrom}
                                            onChange={setDraftRateEffectiveFrom}
                                        />
                                    </FormField>
                                </div>
                                {rateTotalCents > 0n && (
                                    <div className="grid grid-cols-2 gap-3 p-3 border border-border bg-secondary/20 text-sm">
                                        <div>
                                            <p className="text-[11px] text-muted-foreground">حصة الجمعية</p>
                                            <p dir="ltr" className="font-numeral font-bold text-foreground mt-0.5 text-right">
                                                {formatDecimal(activeDeductionTotal)}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-[11px] text-muted-foreground">صافي حصة اليتيم</p>
                                            <p
                                                dir="ltr"
                                                className={`font-numeral font-bold mt-0.5 text-right ${
                                                    computedOrphanCents < 0n ? 'text-status-error' : 'text-status-active'
                                                }`}
                                            >
                                                {fromCents(computedOrphanCents)}
                                            </p>
                                        </div>
                                    </div>
                                )}
                                <p className="text-[11px] text-muted-foreground">
                                    تُحفظ التسعيرة كمسودة بانتظار الاعتماد عند الضغط على «حفظ الخط».
                                </p>
                            </div>
                        )}
                    </div>
                )}
            </Dialog>
        </section>
    );
}
