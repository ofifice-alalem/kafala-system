import { useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import {
    Lock,
    Minus,
    Plus,
    RotateCcw,
    Save,
    Trash2,
} from 'lucide-react';
import {
    Button,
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
}

interface AgeBracketTrackEditorProps {
    gender: 'male' | 'female';
    title: string;
    initialBrackets: AgeBracketItem[];
    canManage: boolean;
    onOpenSavedBracket?: (bracket: AgeBracketItem) => void;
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
    onOpenSavedBracket,
}: AgeBracketTrackEditorProps) {
    const [segments, setSegments] = useState<TrackSegmentDraft[]>(() => buildInitialDraft(gender, initialBrackets));
    const [saving, setSaving] = useState(false);

    // Smooth continuous drag state (decoupled from scale recomputation to prevent jitter)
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

    const getDisplayRangeLabel = (idx: number, seg: TrackSegmentDraft): string => {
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

        if (seg.is_fallback || maxVal === null) {
            return `${minVal}+ سنة`;
        }
        return `${minVal} – ${maxVal} سنة`;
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

                // RTL: moving left (negative deltaX) increases age; moving right decreases age.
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

    const insertBeforeFallback = (insertIndex: number) => {
        if (!canManage) return;
        setSegments((prev) => {
            const target = prev[insertIndex];
            if (!target) return prev;

            const newKey = `new-${gender}-${counterRef.current++}`;

            if (target.is_fallback) {
                const start = target.min_age_years;
                const splitEnd = Math.min(100, start + 5);
                const newSeg: TrackSegmentDraft = {
                    localKey: newKey,
                    id: null,
                    name: 'فئة جديدة',
                    min_age_years: start,
                    max_age_years: splitEnd,
                    alert_months_before: 3,
                    ends_sponsorship_at_max: false,
                    is_fallback: false,
                };
                const updatedFallback: TrackSegmentDraft = {
                    ...target,
                    min_age_years: splitEnd + 1,
                    max_age_years: null,
                };
                const next = [...prev];
                next.splice(insertIndex, 1, newSeg, updatedFallback);
                return next;
            }

            if (target.max_age_years === null || target.max_age_years <= target.min_age_years) {
                return prev;
            }

            const mid = Math.floor((target.min_age_years + target.max_age_years) / 2);
            const updatedCurrent: TrackSegmentDraft = {
                ...target,
                max_age_years: mid,
            };
            const insertedSeg: TrackSegmentDraft = {
                localKey: newKey,
                id: null,
                name: 'فئة جديدة',
                min_age_years: mid + 1,
                max_age_years: target.max_age_years,
                alert_months_before: 3,
                ends_sponsorship_at_max: false,
                is_fallback: false,
            };
            const next = [...prev];
            next.splice(insertIndex, 1, updatedCurrent, insertedSeg);
            return next;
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

    const handleSegmentClick = (seg: TrackSegmentDraft, idx: number) => {
        if (!canManage) return;

        if (!isDirty && seg.id !== null && onOpenSavedBracket) {
            const found = initialBrackets.find((b) => b.id === seg.id);
            if (found) {
                onOpenSavedBracket(found);
                return;
            }
        }

        setDraftDialogIndex(idx);
        setDraftName(seg.name);
        setDraftAlertMonths(String(seg.alert_months_before));
        setDraftEndsAtMax(seg.ends_sponsorship_at_max);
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
                segments: segments.map((s) => ({
                    id: s.id,
                    name: s.name.trim(),
                    min_age_years: s.min_age_years,
                    max_age_years: s.is_fallback ? null : s.max_age_years,
                    alert_months_before: s.alert_months_before,
                    ends_sponsorship_at_max: s.ends_sponsorship_at_max,
                    is_fallback: s.is_fallback,
                })),
            },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
            },
        );
    };

    const handleReset = () => {
        setSegments(buildInitialDraft(gender, initialBrackets));
    };

    const rulerTicks = useMemo(() => {
        const step = activeScaleMax <= 30 ? 3 : 5;
        const ticks: number[] = [];
        for (let t = 0; t <= activeScaleMax; t += step) {
            ticks.push(t);
        }
        return ticks;
    }, [activeScaleMax]);

    const activeDraftSeg = draftDialogIndex !== null ? segments[draftDialogIndex] : null;
    const nodeTone = gender === 'male'
        ? {
              ring: 'border-primary text-primary',
              tint: 'bg-primary/15',
              bar: 'bg-primary',
              stem: 'bg-primary/45',
              activeGlow: 'ring-4 ring-primary/20',
          }
        : {
              ring: 'border-status-warning text-status-warning',
              tint: 'bg-status-warning/15',
              bar: 'bg-status-warning',
              stem: 'bg-status-warning/45',
              activeGlow: 'ring-4 ring-status-warning/20',
          };

    const easeClass = isDragging ? 'transition-none' : 'transition-all duration-200 ease-out';

    return (
        <section className="theme-card overflow-hidden">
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
                        مسار متصل من اليمين (0) إلى اليسار (∞) — انقر على أي فئة لتعديل بياناتها أو اسحب الدائرة لتغيير الحد
                    </p>
                </div>

                {canManage && (
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => insertBeforeFallback(segments.length - 1)}
                        >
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
                <div className="px-10 py-8 min-w-[740px]" dir="rtl">
                    <div ref={trackRef} className="relative select-none">
                        {/* Segment Editorial Callouts (above axis) */}
                        <div className="relative h-[88px] mb-1">
                            {segments.map((seg, idx) => {
                                const startAge = getVisualStartAge(idx, seg);
                                const endAge = seg.is_fallback
                                    ? activeScaleMax
                                    : getVisualBoundaryAge(idx, seg);
                                const rightPct = toPct(startAge);
                                const widthPct = Math.max(4, toPct(endAge) - rightPct);
                                const canSplit = !seg.is_fallback && seg.max_age_years !== null && seg.max_age_years > seg.min_age_years;

                                return (
                                    <div
                                        key={seg.localKey}
                                        style={{ right: `${rightPct}%`, width: `${widthPct}%` }}
                                        className={`absolute bottom-0 flex flex-col items-center ${easeClass}`}
                                    >
                                        <button
                                            type="button"
                                            onClick={() => handleSegmentClick(seg, idx)}
                                            className={`group relative max-w-full px-3 py-1.5 text-center transition-colors ${
                                                canManage ? 'hover:bg-secondary/25 cursor-pointer' : 'cursor-default'
                                            }`}
                                        >
                                            <p className="font-numeral text-[11px] font-semibold tracking-wide text-muted-foreground whitespace-nowrap">
                                                {getDisplayRangeLabel(idx, seg)}
                                            </p>
                                            <p className="mt-0.5 inline-flex items-center justify-center gap-1.5 text-sm font-bold text-foreground whitespace-nowrap">
                                                {seg.is_fallback && (
                                                    <Lock className="h-3.5 w-3.5 shrink-0 text-muted-foreground" />
                                                )}
                                                <span>{seg.name}</span>
                                            </p>
                                            <div className="mt-1 flex items-center justify-center gap-2 text-xs whitespace-nowrap">
                                                {seg.current_rate ? (
                                                    <span className="font-numeral font-bold text-status-active">
                                                        {formatDecimal(seg.current_rate.total_amount)}
                                                    </span>
                                                ) : seg.is_fallback ? (
                                                    <span className="text-[11px] text-muted-foreground">فئة عليا محمية</span>
                                                ) : (
                                                    <span className="text-[11px] text-muted-foreground">
                                                        {seg.id === null ? 'جديدة' : 'بدون تسعيرة'}
                                                    </span>
                                                )}
                                                {seg.pending_rate && (
                                                    <>
                                                        <span className="text-border">·</span>
                                                        <span className="font-numeral text-[11px] font-semibold text-status-warning">
                                                            مسودة {formatDecimal(seg.pending_rate.total_amount)}
                                                        </span>
                                                    </>
                                                )}
                                            </div>
                                        </button>

                                        {canManage && canSplit && (
                                            <button
                                                type="button"
                                                aria-label={`تقسيم ${seg.name}`}
                                                title={`تقسيم ${seg.name}`}
                                                onClick={() => insertBeforeFallback(idx)}
                                                className="mt-1 inline-flex h-5 w-5 items-center justify-center border border-border bg-background text-muted-foreground hover:text-foreground hover:border-primary opacity-0 hover:opacity-100 focus:opacity-100 transition-opacity"
                                            >
                                                <Plus className="h-3 w-3" />
                                            </button>
                                        )}

                                        {/* Quiet hairline stem connecting callout to axis */}
                                        <span
                                            aria-hidden="true"
                                            className={`mt-1 w-px h-4 ${
                                                seg.is_fallback
                                                    ? 'border-r border-dashed border-muted-foreground/50 bg-transparent'
                                                    : nodeTone.stem
                                            }`}
                                        />
                                    </div>
                                );
                            })}
                        </div>

                        {/* Horizontal Timeline Axis */}
                        <div className="relative h-12">
                            {/* Full base hairline */}
                            <span
                                aria-hidden="true"
                                className="absolute inset-x-0 top-1/2 -translate-y-1/2 h-[2px] bg-border"
                            />

                            {/* Smooth segment bars */}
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

                            {/* Start Node (0) on the far right */}
                            <span
                                aria-label="بداية المسار: 0"
                                style={{ right: '0%' }}
                                className={`absolute top-1/2 -translate-y-1/2 translate-x-1/2 z-20 h-9 w-9 rounded-full border-2 bg-background overflow-hidden flex items-center justify-center font-numeral text-xs font-bold shadow-xs ${nodeTone.ring}`}
                            >
                                <span aria-hidden="true" className={`absolute inset-0 ${nodeTone.tint}`} />
                                <span className="relative z-10 leading-none">0</span>
                            </span>

                            {/* End Node (∞) on the far left */}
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
                                            aria-label={`سحب الحد الفاصل بعد ${seg.name}`}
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

                        {/* Precision - / + controls directly underneath movable nodes */}
                        {canManage && (
                            <div className="relative h-8 mt-2">
                                {segments.slice(0, -1).map((seg, idx) => {
                                    const visualAge = getVisualBoundaryAge(idx, seg);
                                    const rightPct = toPct(visualAge);

                                    return (
                                        <div
                                            key={`ctrl-${seg.localKey}`}
                                            style={{ right: `${rightPct}%` }}
                                            className={`absolute top-0 translate-x-1/2 z-20 flex items-center border border-border bg-background ${easeClass}`}
                                        >
                                            <button
                                                type="button"
                                                aria-label={`زيادة الحد الأقصى لـ ${seg.name}`}
                                                title="زيادة سنة"
                                                onClick={() => shiftBoundary(idx, (seg.max_age_years ?? 0) + 1)}
                                                className="h-6 w-6 flex items-center justify-center text-muted-foreground hover:text-foreground hover:bg-secondary/30 transition-colors"
                                            >
                                                <Plus className="h-3 w-3" />
                                            </button>
                                            <span className="h-4 w-px bg-border" />
                                            <button
                                                type="button"
                                                aria-label={`إنقاص الحد الأقصى لـ ${seg.name}`}
                                                title="إنقاص سنة"
                                                onClick={() => shiftBoundary(idx, (seg.max_age_years ?? 0) - 1)}
                                                className="h-6 w-6 flex items-center justify-center text-muted-foreground hover:text-foreground hover:bg-secondary/30 transition-colors"
                                            >
                                                <Minus className="h-3 w-3" />
                                            </button>
                                        </div>
                                    );
                                })}
                            </div>
                        )}

                        {/* Quiet RTL Ruler */}
                        <div className="relative h-5 mt-2 border-t border-border/60">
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
                title={activeDraftSeg?.is_fallback ? 'تعديل الفئة العليا المحمية' : 'تعديل بيانات الشريحة'}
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
                    </div>
                )}
            </Dialog>
        </section>
    );
}
