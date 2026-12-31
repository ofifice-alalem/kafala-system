import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Calendar, ChevronLeft, ChevronRight } from 'lucide-react';
import { cn } from '../../src/lib/utils';
import { Input, Label } from '../ui';

/* ---------- FormField ---------- */
export interface FormFieldProps {
  label: string;
  htmlFor?: string;
  required?: boolean;
  hint?: string;
  error?: string;
  children: React.ReactNode;
  className?: string;
}

export const FormField: React.FC<FormFieldProps> = ({
  label,
  htmlFor,
  required,
  hint,
  error,
  children,
  className,
}) => (
  <div className={cn('space-y-1.5', className)}>
    <Label htmlFor={htmlFor} required={required}>
      {label}
    </Label>
    {children}
    {error ? (
      <p className="text-xs text-status-error font-medium">{error}</p>
    ) : (
      hint && <p className="text-xs text-muted-foreground">{hint}</p>
    )}
  </div>
);

/* ---------- DatePicker (Custom MIRAGE Portal Calendar) ---------- */
export interface DatePickerProps {
  id?: string;
  value: string; // YYYY-MM-DD or ''
  onChange: (value: string) => void;
  placeholder?: string;
  disabled?: boolean;
  error?: boolean;
  className?: string;
}

const ARABIC_MONTHS = [
  'يناير',
  'فبراير',
  'مارس',
  'أبريل',
  'مايو',
  'يونيو',
  'يوليو',
  'أغسطس',
  'سبتمبر',
  'أكتوبر',
  'نوفمبر',
  'ديسمبر',
];

const WEEKDAYS_AR = ['أح', 'إث', 'ثل', 'أر', 'خم', 'جم', 'سب'];
const POPUP_WIDTH = 286;
const POPUP_ESTIMATED_HEIGHT = 350;
const POPUP_OFFSET = 8;

function parseIsoDate(raw: string): Date | null {
  if (!raw || !/^\d{4}-\d{2}-\d{2}$/.test(raw)) return null;
  const [y, m, d] = raw.split('-').map(Number);
  const date = new Date(y, m - 1, d);
  return Number.isNaN(date.getTime()) ? null : date;
}

function toIsoDate(year: number, monthIndex: number, day: number): string {
  return `${year}-${String(monthIndex + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

function formatDisplayDate(raw: string): string {
  const parsed = parseIsoDate(raw);
  if (!parsed) return '';
  return `${parsed.getFullYear()} / ${String(parsed.getMonth() + 1).padStart(2, '0')} / ${String(
    parsed.getDate()
  ).padStart(2, '0')}`;
}

export const DatePicker: React.FC<DatePickerProps> = ({
  id,
  value,
  onChange,
  placeholder = 'YYYY / MM / DD',
  disabled = false,
  error = false,
  className,
}) => {
  const triggerRef = useRef<HTMLButtonElement | null>(null);
  const popupRef = useRef<HTMLDivElement | null>(null);
  const [open, setOpen] = useState(false);
  const [coords, setCoords] = useState<{ top?: number; bottom?: number; left: number } | null>(null);

  const selectedDate = useMemo(() => parseIsoDate(value), [value]);
  const today = useMemo(() => new Date(), []);
  const todayIso = toIsoDate(today.getFullYear(), today.getMonth(), today.getDate());

  const [viewYear, setViewYear] = useState<number>(() => selectedDate?.getFullYear() ?? today.getFullYear());
  const [viewMonth, setViewMonth] = useState<number>(() => selectedDate?.getMonth() ?? today.getMonth());

  const updatePosition = useCallback(() => {
    const el = triggerRef.current;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const spaceBelow = window.innerHeight - rect.bottom;
    const spaceAbove = rect.top;
    const openUp = spaceBelow < POPUP_ESTIMATED_HEIGHT + POPUP_OFFSET && spaceAbove > spaceBelow;

    const minLeft = 12;
    const maxLeft = Math.max(minLeft, window.innerWidth - POPUP_WIDTH - 12);
    const left = Math.min(Math.max(rect.left, minLeft), maxLeft);

    setCoords(
      openUp
        ? { bottom: window.innerHeight - rect.top + POPUP_OFFSET, left }
        : { top: rect.bottom + POPUP_OFFSET, left }
    );
  }, []);

  useEffect(() => {
    if (!open) return;
    if (selectedDate) {
      setViewYear(selectedDate.getFullYear());
      setViewMonth(selectedDate.getMonth());
    }
    updatePosition();
  }, [open, selectedDate, updatePosition]);

  useEffect(() => {
    if (!open) return;
    const onPointerDown = (e: MouseEvent) => {
      const target = e.target as Node;
      if (triggerRef.current?.contains(target) || popupRef.current?.contains(target)) return;
      setOpen(false);
    };
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setOpen(false);
    };
    document.addEventListener('mousedown', onPointerDown);
    document.addEventListener('keydown', onKeyDown);
    window.addEventListener('resize', updatePosition);
    window.addEventListener('scroll', updatePosition, true);
    return () => {
      document.removeEventListener('mousedown', onPointerDown);
      document.removeEventListener('keydown', onKeyDown);
      window.removeEventListener('resize', updatePosition);
      window.removeEventListener('scroll', updatePosition, true);
    };
  }, [open, updatePosition]);

  const calendarCells = useMemo(() => {
    const firstDayOfWeek = new Date(viewYear, viewMonth, 1).getDay();
    const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
    const daysInPrevMonth = new Date(viewYear, viewMonth, 0).getDate();
    const cells: Array<{ year: number; month: number; day: number; inCurrentMonth: boolean; iso: string }> = [];

    for (let i = firstDayOfWeek - 1; i >= 0; i--) {
      const day = daysInPrevMonth - i;
      const m = viewMonth === 0 ? 11 : viewMonth - 1;
      const y = viewMonth === 0 ? viewYear - 1 : viewYear;
      cells.push({ year: y, month: m, day, inCurrentMonth: false, iso: toIsoDate(y, m, day) });
    }
    for (let day = 1; day <= daysInMonth; day++) {
      cells.push({ year: viewYear, month: viewMonth, day, inCurrentMonth: true, iso: toIsoDate(viewYear, viewMonth, day) });
    }
    const remaining = 42 - cells.length;
    for (let day = 1; day <= remaining; day++) {
      const m = viewMonth === 11 ? 0 : viewMonth + 1;
      const y = viewMonth === 11 ? viewYear + 1 : viewYear;
      cells.push({ year: y, month: m, day, inCurrentMonth: false, iso: toIsoDate(y, m, day) });
    }
    return cells;
  }, [viewYear, viewMonth]);

  const goPrevMonth = () => {
    if (viewMonth === 0) {
      setViewMonth(11);
      setViewYear((y) => y - 1);
    } else {
      setViewMonth((m) => m - 1);
    }
  };

  const goNextMonth = () => {
    if (viewMonth === 11) {
      setViewMonth(0);
      setViewYear((y) => y + 1);
    } else {
      setViewMonth((m) => m + 1);
    }
  };

  return (
    <div className={cn('relative w-full', className)}>
      <button
        ref={triggerRef}
        id={id}
        type="button"
        disabled={disabled}
        aria-haspopup="dialog"
        aria-expanded={open}
        onClick={() => setOpen((o) => !o)}
        className={cn(
          'flex h-10 w-full items-center justify-between gap-2 rounded-[var(--radius-control)] border bg-card/60 px-3 text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50',
          error
            ? 'border-destructive focus-visible:ring-destructive'
            : open
            ? 'border-primary'
            : 'border-input hover:border-primary/50'
        )}
      >
        <span dir="ltr" className={cn('font-numeral text-xs', value ? 'text-foreground' : 'text-muted-foreground')}>
          {value ? formatDisplayDate(value) : placeholder}
        </span>
        <Calendar className="h-4 w-4 shrink-0 text-muted-foreground" strokeWidth={1.6} />
      </button>

      {open &&
        coords &&
        createPortal(
          <div
            ref={popupRef}
            role="dialog"
            dir="rtl"
            style={{
              position: 'fixed',
              width: `${POPUP_WIDTH}px`,
              left: `${coords.left}px`,
              ...(coords.top !== undefined ? { top: `${coords.top}px` } : {}),
              ...(coords.bottom !== undefined ? { bottom: `${coords.bottom}px` } : {}),
            }}
            className="glass-modal anim-popover-in z-[200] p-4 border border-border"
          >
            {/* Month / Year Navigation */}
            <div className="mb-3 flex items-center justify-between gap-2 border-b border-border pb-3">
              <div className="flex items-baseline gap-1.5">
                <span className="text-sm font-bold text-foreground">{ARABIC_MONTHS[viewMonth]}</span>
                <span className="font-numeral text-sm text-muted-foreground">{viewYear}</span>
              </div>
              <div className="flex items-center gap-1">
                <button
                  type="button"
                  aria-label="الشهر السابق"
                  onClick={goPrevMonth}
                  className="flex h-7 w-7 items-center justify-center rounded-[var(--radius-control)] border border-border text-muted-foreground transition-colors hover:border-primary hover:text-primary"
                >
                  <ChevronRight className="h-3.5 w-3.5" />
                </button>
                <button
                  type="button"
                  aria-label="الشهر التالي"
                  onClick={goNextMonth}
                  className="flex h-7 w-7 items-center justify-center rounded-[var(--radius-control)] border border-border text-muted-foreground transition-colors hover:border-primary hover:text-primary"
                >
                  <ChevronLeft className="h-3.5 w-3.5" />
                </button>
              </div>
            </div>

            {/* Weekdays */}
            <div className="mb-1 grid grid-cols-7 gap-1 text-center">
              {WEEKDAYS_AR.map((d) => (
                <span key={d} className="py-1 text-[11px] font-medium text-muted-foreground">
                  {d}
                </span>
              ))}
            </div>

            {/* Days Grid */}
            <div className="grid grid-cols-7 gap-1">
              {calendarCells.map((cell) => {
                const isSelected = cell.iso === value;
                const isToday = cell.iso === todayIso;
                return (
                  <button
                    key={cell.iso}
                    type="button"
                    onClick={() => {
                      onChange(cell.iso);
                      setOpen(false);
                    }}
                    className={cn(
                      'font-numeral flex h-8 w-full items-center justify-center rounded-[var(--radius-control)] text-xs transition-colors',
                      isSelected
                        ? 'bg-primary font-semibold text-primary-foreground'
                        : isToday
                        ? 'border border-primary/70 text-foreground hover:bg-primary/15'
                        : cell.inCurrentMonth
                        ? 'text-foreground hover:bg-primary/15'
                        : 'text-muted-foreground/40 hover:bg-secondary/60 hover:text-muted-foreground'
                    )}
                  >
                    {cell.day}
                  </button>
                );
              })}
            </div>

            {/* Footer Actions */}
            <div className="mt-3 grid grid-cols-2 gap-2 border-t border-border pt-3">
              <button
                type="button"
                onClick={() => {
                  onChange(todayIso);
                  setOpen(false);
                }}
                className="h-8 rounded-[var(--radius-control)] border border-primary-border text-xs font-semibold text-primary transition-colors hover:bg-primary/15"
              >
                اليوم
              </button>
              <button
                type="button"
                onClick={() => {
                  onChange('');
                  setOpen(false);
                }}
                className="h-8 rounded-[var(--radius-control)] border border-border text-xs font-medium text-muted-foreground transition-colors hover:border-foreground/40 hover:text-foreground"
              >
                مسح
              </button>
            </div>
          </div>,
          document.body
        )}
    </div>
  );
};

/* ---------- RangeInput ---------- */
export interface RangeInputProps {
  min: string;
  max: string;
  onMinChange: (val: string) => void;
  onMaxChange: (val: string) => void;
  minPlaceholder?: string;
  maxPlaceholder?: string;
}

export const RangeInput: React.FC<RangeInputProps> = ({
  min,
  max,
  onMinChange,
  onMaxChange,
  minPlaceholder = 'من',
  maxPlaceholder = 'إلى',
}) => (
  <div className="grid grid-cols-2 gap-2">
    <Input
      type="number"
      value={min}
      onChange={(e) => onMinChange(e.target.value)}
      placeholder={minPlaceholder}
      className="font-numeral"
    />
    <Input
      type="number"
      value={max}
      onChange={(e) => onMaxChange(e.target.value)}
      placeholder={maxPlaceholder}
      className="font-numeral"
    />
  </div>
);
