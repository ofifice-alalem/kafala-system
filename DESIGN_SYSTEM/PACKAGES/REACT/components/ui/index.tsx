import React, { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { cn } from '../../src/lib/utils';
import { Check, ChevronDown, AlertCircle, CheckCircle2, Info, AlertTriangle, Pencil, X } from 'lucide-react';

/* ---------- Button ---------- */
export type ButtonVariant = 'primary' | 'secondary' | 'outline' | 'ghost' | 'destructive';
export type ButtonSize = 'sm' | 'md' | 'lg';

export interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: ButtonVariant;
  size?: ButtonSize;
}

const buttonVariants: Record<ButtonVariant, string> = {
  primary:
    'bg-primary text-primary-foreground border border-primary hover:bg-primary-hover hover:border-primary-hover shadow-sm',
  secondary:
    'bg-secondary text-secondary-foreground border border-border hover:bg-muted hover:border-primary/40',
  outline:
    'bg-card/40 text-foreground border border-border hover:bg-primary/10 hover:border-primary/60 hover:text-primary',
  ghost:
    'bg-transparent text-muted-foreground hover:text-foreground hover:bg-secondary/80 border border-transparent',
  destructive:
    'bg-destructive text-destructive-foreground border border-destructive hover:opacity-90 shadow-sm',
};

const buttonSizes: Record<ButtonSize, string> = {
  sm: 'h-8 px-3.5 text-xs gap-1.5',
  md: 'h-10 px-5 text-sm gap-2',
  lg: 'h-11 px-7 text-sm gap-2.5',
};

export const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(
  ({ className, variant = 'primary', size = 'md', type = 'button', ...props }, ref) => (
    <button
      ref={ref}
      type={type}
      className={cn(
        'inline-flex items-center justify-center font-semibold tracking-wide transition-all duration-150 rounded-[var(--radius-control)] active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-1 focus-visible:ring-offset-background disabled:opacity-45 disabled:pointer-events-none whitespace-nowrap cursor-pointer',
        buttonVariants[variant],
        buttonSizes[size],
        className
      )}
      {...props}
    />
  )
);
Button.displayName = 'Button';

/* ---------- IconButton ---------- */
export interface IconButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: 'outline' | 'ghost' | 'primary';
  size?: 'sm' | 'md' | 'lg';
  label: string;
}

export const IconButton = React.forwardRef<HTMLButtonElement, IconButtonProps>(
  ({ className, variant = 'outline', size = 'md', label, type = 'button', ...props }, ref) => {
    const sizeCls = size === 'sm' ? 'h-8 w-8' : size === 'lg' ? 'h-11 w-11' : 'h-10 w-10';
    const varCls =
      variant === 'primary'
        ? 'bg-primary text-primary-foreground hover:bg-primary-hover border border-primary shadow-sm'
        : variant === 'ghost'
        ? 'bg-transparent text-muted-foreground hover:text-foreground hover:bg-secondary/80 border border-transparent'
        : 'bg-card/40 text-foreground border border-border hover:bg-primary/10 hover:border-primary/60 hover:text-primary';

    return (
      <button
        ref={ref}
        type={type}
        aria-label={label}
        title={label}
        className={cn(
          'inline-flex items-center justify-center transition-all duration-150 rounded-[var(--radius-control)] active:scale-[0.96] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-45 disabled:pointer-events-none cursor-pointer',
          sizeCls,
          varCls,
          className
        )}
        {...props}
      />
    );
  }
);
IconButton.displayName = 'IconButton';

/* ---------- Label ---------- */
export interface LabelProps extends React.LabelHTMLAttributes<HTMLLabelElement> {
  required?: boolean;
}

export const Label: React.FC<LabelProps> = ({ className, children, required, ...props }) => (
  <label
    className={cn('text-sm font-medium text-foreground leading-none inline-flex items-center gap-1', className)}
    {...props}
  >
    {children}
    {required && <span className="text-destructive">*</span>}
  </label>
);

/* ---------- Input ---------- */
export interface InputProps extends React.InputHTMLAttributes<HTMLInputElement> {
  error?: boolean;
}

export const Input = React.forwardRef<HTMLInputElement, InputProps>(({ className, error, ...props }, ref) => (
  <input
    ref={ref}
    className={cn(
      'flex h-10 w-full rounded-[var(--radius-control)] border bg-card/60 px-3 py-2 text-sm text-foreground placeholder:text-muted-foreground transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50',
      error ? 'border-destructive focus-visible:ring-destructive' : 'border-input hover:border-primary/50',
      className
    )}
    {...props}
  />
));
Input.displayName = 'Input';

/* ---------- Textarea ---------- */
export interface TextareaProps extends React.TextareaHTMLAttributes<HTMLTextAreaElement> {
  error?: boolean;
}

export const Textarea = React.forwardRef<HTMLTextAreaElement, TextareaProps>(({ className, error, ...props }, ref) => (
  <textarea
    ref={ref}
    className={cn(
      'flex min-h-[88px] w-full rounded-[var(--radius-control)] border bg-card/60 px-3 py-2 text-sm text-foreground placeholder:text-muted-foreground transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50 resize-y',
      error ? 'border-destructive focus-visible:ring-destructive' : 'border-input hover:border-primary/50',
      className
    )}
    {...props}
  />
));
Textarea.displayName = 'Textarea';

/* ---------- Select (Custom MIRAGE Dropdown) ---------- */
export interface SelectOption {
  value: string;
  label: string;
}

export interface SelectProps {
  id?: string;
  value?: string;
  onChange?: (e: { target: { value: string } }) => void;
  options: SelectOption[];
  placeholder?: string;
  error?: boolean;
  disabled?: boolean;
  className?: string;
}

export const Select: React.FC<SelectProps> = ({
  id,
  value = '',
  onChange,
  options,
  placeholder = 'اختر...',
  error,
  disabled,
  className,
}) => {
  const [open, setOpen] = useState(false);
  const [coords, setCoords] = useState<{ top: number; left: number; width: number; flip: boolean }>({
    top: 0,
    left: 0,
    width: 0,
    flip: false,
  });
  const triggerRef = useRef<HTMLButtonElement>(null);
  const menuRef = useRef<HTMLUListElement>(null);

  const selected = options.find((opt) => opt.value === value);

  const updatePosition = () => {
    const el = triggerRef.current;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const estimatedHeight = Math.min((options.length + (placeholder ? 1 : 0)) * 40 + 8, 240);
    const spaceBelow = window.innerHeight - rect.bottom - 12;
    const flip = spaceBelow < estimatedHeight && rect.top > estimatedHeight;
    setCoords({
      top: flip ? rect.top - 6 : rect.bottom + 6,
      left: rect.left,
      width: rect.width,
      flip,
    });
  };

  useLayoutEffect(() => {
    if (open) updatePosition();
  }, [open, options.length]);

  useEffect(() => {
    if (!open) return;
    const handleOutside = (e: MouseEvent) => {
      const target = e.target as Node;
      if (triggerRef.current?.contains(target) || menuRef.current?.contains(target)) return;
      setOpen(false);
    };
    const handleKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setOpen(false);
    };
    const handleScrollOrResize = (e: Event) => {
      if (menuRef.current && e.target instanceof Node && menuRef.current.contains(e.target)) return;
      updatePosition();
    };
    document.addEventListener('mousedown', handleOutside);
    window.addEventListener('keydown', handleKey);
    window.addEventListener('scroll', handleScrollOrResize, true);
    window.addEventListener('resize', handleScrollOrResize);
    return () => {
      document.removeEventListener('mousedown', handleOutside);
      window.removeEventListener('keydown', handleKey);
      window.removeEventListener('scroll', handleScrollOrResize, true);
      window.removeEventListener('resize', handleScrollOrResize);
    };
  }, [open]);

  const choose = (val: string) => {
    onChange?.({ target: { value: val } });
    setOpen(false);
  };

  return (
    <div className={cn('relative w-full', className)}>
      <button
        ref={triggerRef}
        id={id}
        type="button"
        disabled={disabled}
        aria-haspopup="listbox"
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
        <span className={cn('truncate text-right', selected ? 'text-foreground' : 'text-muted-foreground')}>
          {selected ? selected.label : placeholder}
        </span>
        <ChevronDown
          className={cn(
            'h-4 w-4 shrink-0 text-muted-foreground transition-transform duration-150',
            open && 'rotate-180 text-primary'
          )}
        />
      </button>

      {open &&
        createPortal(
          <ul
            ref={menuRef}
            role="listbox"
            dir="rtl"
            style={{
              position: 'fixed',
              top: coords.top,
              left: coords.left,
              width: coords.width,
              transform: coords.flip ? 'translateY(-100%)' : undefined,
            }}
            className="glass-popover anim-popover-in z-[200] max-h-60 overflow-y-auto divide-y divide-border/60"
          >
            {placeholder && (
              <li role="option" aria-selected={value === ''}>
                <button
                  type="button"
                  onClick={() => choose('')}
                  className={cn(
                    'w-full flex items-center justify-between px-3 py-2.5 text-sm text-right transition-colors hover:bg-primary/15 hover:text-foreground',
                    value === '' ? 'text-primary font-medium' : 'text-muted-foreground'
                  )}
                >
                  <span className="truncate">{placeholder}</span>
                  {value === '' && <Check className="h-3.5 w-3.5 shrink-0 text-primary" />}
                </button>
              </li>
            )}
            {options.map((opt) => {
              const isSelected = opt.value === value;
              return (
                <li key={opt.value} role="option" aria-selected={isSelected}>
                  <button
                    type="button"
                    onClick={() => choose(opt.value)}
                    className={cn(
                      'w-full flex items-center justify-between gap-2 px-3 py-2.5 text-sm text-right transition-colors',
                      isSelected
                        ? 'bg-primary-subtle text-primary-subtle-foreground font-medium'
                        : 'text-foreground hover:bg-primary/15 hover:text-foreground'
                    )}
                  >
                    <span className="truncate">{opt.label}</span>
                    {isSelected && <Check className="h-3.5 w-3.5 shrink-0 text-primary" />}
                  </button>
                </li>
              );
            })}
          </ul>,
          document.body
        )}
    </div>
  );
};

/* ---------- Checkbox ---------- */
export interface CheckboxProps {
  checked: boolean;
  onChange: (checked: boolean) => void;
  label?: string;
  disabled?: boolean;
}

export const Checkbox: React.FC<CheckboxProps> = ({ checked, onChange, label, disabled }) => (
  <button
    type="button"
    role="checkbox"
    aria-checked={checked}
    disabled={disabled}
    onClick={() => onChange(!checked)}
    className={cn(
      'inline-flex items-center gap-2.5 text-sm text-foreground select-none cursor-pointer transition-opacity disabled:opacity-45',
      disabled && 'pointer-events-none'
    )}
  >
    <span
      className={cn(
        'flex h-[18px] w-[18px] shrink-0 items-center justify-center rounded-[calc(var(--radius-control)*0.45)] border transition-all duration-150',
        checked
          ? 'bg-primary border-primary text-primary-foreground shadow-sm'
          : 'border-input bg-card/60 hover:border-primary/70 hover:bg-primary/5'
      )}
    >
      {checked && <Check className="h-3 w-3 stroke-[3]" />}
    </span>
    {label && <span className="leading-none">{label}</span>}
  </button>
);

/* ---------- Switch ---------- */
export interface SwitchProps {
  checked: boolean;
  onChange: (checked: boolean) => void;
  label?: string;
  disabled?: boolean;
}

export const Switch: React.FC<SwitchProps> = ({ checked, onChange, label, disabled }) => (
  <button
    type="button"
    role="switch"
    aria-checked={checked}
    disabled={disabled}
    onClick={() => onChange(!checked)}
    className="inline-flex items-center gap-2.5 text-sm text-foreground select-none cursor-pointer disabled:opacity-45"
  >
    <span
      className={cn(
        'relative inline-flex h-6 w-11 shrink-0 items-center rounded-[var(--radius-badge)] border transition-colors duration-200',
        checked ? 'bg-primary border-primary' : 'bg-secondary border-input hover:border-primary/50'
      )}
    >
      <span
        className={cn(
          'absolute top-1/2 -translate-y-1/2 h-4 w-4 rounded-[var(--radius-badge)] bg-white shadow-sm transition-all duration-200',
          checked ? 'left-0.5' : 'right-0.5'
        )}
      />
    </span>
    {label && <span className="leading-none">{label}</span>}
  </button>
);

/* ---------- Badge ---------- */
export type BadgeVariant = 'default' | 'primary' | 'success' | 'warning' | 'info' | 'destructive' | 'outline';

export interface BadgeProps extends React.HTMLAttributes<HTMLSpanElement> {
  variant?: BadgeVariant;
}

const badgeStyles: Record<BadgeVariant, string> = {
  default: 'bg-secondary text-secondary-foreground border-border',
  primary: 'bg-primary-subtle text-primary-subtle-foreground border-primary-border',
  success: 'bg-success-subtle text-success-subtle-foreground border-success-border',
  warning: 'bg-warning-subtle text-warning-subtle-foreground border-warning-border',
  info: 'bg-info-subtle text-info-subtle-foreground border-info-border',
  destructive: 'bg-destructive-subtle text-destructive-subtle-foreground border-destructive-border',
  outline: 'bg-transparent text-foreground border-border',
};

export const Badge: React.FC<BadgeProps> = ({ className, variant = 'default', ...props }) => (
  <span
    className={cn(
      'inline-flex items-center border px-2 py-0.5 text-xs font-medium rounded-[var(--radius-badge)] whitespace-nowrap',
      badgeStyles[variant],
      className
    )}
    {...props}
  />
);

/* ---------- Alert (calm architectural surface + semantic accent stripe) ---------- */
export type AlertVariant = 'info' | 'success' | 'warning' | 'destructive' | 'update';

export interface AlertProps {
  variant?: AlertVariant;
  title?: string;
  children: React.ReactNode;
  className?: string;
}

const alertMeta: Record<
  AlertVariant,
  { border: string; iconCls: string; timerCls: string; Icon: React.FC<{ className?: string }> }
> = {
  info: {
    border: 'border-status-info/55',
    iconCls: 'text-status-info',
    timerCls: 'bg-status-info',
    Icon: Info,
  },
  success: {
    border: 'border-status-active/55',
    iconCls: 'text-status-active',
    timerCls: 'bg-status-active',
    Icon: CheckCircle2,
  },
  warning: {
    border: 'border-status-warning/55',
    iconCls: 'text-status-warning',
    timerCls: 'bg-status-warning',
    Icon: AlertTriangle,
  },
  destructive: {
    border: 'border-status-error/55',
    iconCls: 'text-status-error',
    timerCls: 'bg-status-error',
    Icon: AlertCircle,
  },
  update: {
    border: 'border-status-update/55',
    iconCls: 'text-status-update',
    timerCls: 'bg-status-update',
    Icon: Pencil,
  },
};

export const Alert: React.FC<AlertProps> = ({ variant = 'info', title, children, className }) => {
  const { border, iconCls, Icon } = alertMeta[variant];
  return (
    <div
      role="alert"
      className={cn(
        'rounded-[var(--radius-card)] bg-card/35 flex items-start gap-3 p-4 text-sm border-2 transition-colors',
        border,
        className
      )}
    >
      <Icon className={cn('h-4 w-4 shrink-0 mt-0.5', iconCls)} />
      <div className="space-y-1 min-w-0">
        {title && <p className="font-bold text-foreground leading-none">{title}</p>}
        <div className="leading-relaxed text-muted-foreground text-[13px]">{children}</div>
      </div>
    </div>
  );
};

/* ---------- Card ---------- */
export const Card: React.FC<React.HTMLAttributes<HTMLDivElement>> = ({ className, ...props }) => (
  <div className={cn('theme-card p-5', className)} {...props} />
);

/* ---------- Tooltip ---------- */
export interface TooltipProps {
  content: string;
  children: React.ReactNode;
}

export const Tooltip: React.FC<TooltipProps> = ({ content, children }) => {
  const [open, setOpen] = useState(false);
  return (
    <span
      className="relative inline-flex"
      onMouseEnter={() => setOpen(true)}
      onMouseLeave={() => setOpen(false)}
      onFocus={() => setOpen(true)}
      onBlur={() => setOpen(false)}
    >
      {children}
      {open && (
        <span
          role="tooltip"
          className="glass-popover absolute bottom-full left-1/2 -translate-x-1/2 mb-2 z-50 px-2.5 py-1 text-xs whitespace-nowrap pointer-events-none"
        >
          {content}
        </span>
      )}
    </span>
  );
};

/* ---------- Toast (semantic accent + bottom countdown timer bar) ---------- */
export interface ToastItem {
  id: string;
  title: string;
  description?: string;
  variant?: AlertVariant;
  durationMs?: number;
}

export const ToastContainer: React.FC<{ toasts: ToastItem[]; onDismiss: (id: string) => void }> = ({
  toasts,
  onDismiss,
}) => {
  if (toasts.length === 0) return null;
  return (
    <div className="fixed bottom-5 left-5 z-[100] flex flex-col gap-2.5 w-80 max-w-[calc(100vw-2.5rem)]">
      {toasts.map((t) => {
        const variant = t.variant ?? 'info';
        const duration = t.durationMs ?? 3600;
        const { border, iconCls, timerCls, Icon } = alertMeta[variant];
        return (
          <div
            key={t.id}
            className={cn(
              'anim-popover-in relative overflow-hidden rounded-[var(--radius-control)] bg-background/95 backdrop-blur-md shadow-lg flex items-start gap-3 p-3.5 pb-4 text-sm border-2',
              border
            )}
          >
            <Icon className={cn('h-4 w-4 shrink-0 mt-0.5', iconCls)} />
            <div className="flex-1 min-w-0">
              <p className="font-bold text-foreground leading-snug">{t.title}</p>
              {t.description && <p className="text-xs text-muted-foreground mt-0.5">{t.description}</p>}
            </div>
            <button
              type="button"
              onClick={() => onDismiss(t.id)}
              className="text-muted-foreground hover:text-foreground transition-colors"
              aria-label="إغلاق"
            >
              <X className="h-3.5 w-3.5" />
            </button>
            <span
              aria-hidden="true"
              className={cn('absolute bottom-0 right-0 left-0 h-[3px] origin-right opacity-85', timerCls)}
              style={{ animation: `mirageToastTimer ${duration}ms linear forwards` }}
            />
          </div>
        );
      })}
    </div>
  );
};

/* ---------- Avatar (image or initials fallback) ---------- */
export interface AvatarProps {
  src?: string;
  name: string;
  size?: 'sm' | 'md' | 'lg';
  className?: string;
}

const avatarSizes: Record<'sm' | 'md' | 'lg', string> = {
  sm: 'h-8 w-8 text-xs',
  md: 'h-10 w-10 text-sm',
  lg: 'h-12 w-12 text-base',
};

function getInitials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return '?';
  if (parts.length === 1) return parts[0].slice(0, 1);
  return `${parts[0][0]}${parts[1][0]}`;
}

export const Avatar: React.FC<AvatarProps> = ({ src, name, size = 'md', className }) => {
  const [imgFailed, setImgFailed] = useState(false);
  return (
    <span
      title={name}
      aria-label={name}
      className={cn(
        'inline-flex shrink-0 items-center justify-center overflow-hidden rounded-[var(--radius-badge)] border border-border bg-primary-subtle text-primary-subtle-foreground font-bold select-none',
        avatarSizes[size],
        className
      )}
    >
      {src && !imgFailed ? (
        <img src={src} alt={name} className="h-full w-full object-cover" onError={() => setImgFailed(true)} />
      ) : (
        getInitials(name)
      )}
    </span>
  );
};

/* ---------- DropdownMenu (Portal action menu & user account menu) ---------- */
export interface DropdownMenuItem {
  id: string;
  label: string;
  icon?: React.ReactNode;
  destructive?: boolean;
  onSelect: () => void;
}

export interface DropdownMenuProps {
  trigger: React.ReactNode;
  items: DropdownMenuItem[];
  header?: React.ReactNode;
  align?: 'start' | 'end';
  className?: string;
}

export const DropdownMenu: React.FC<DropdownMenuProps> = ({
  trigger,
  items,
  header,
  align = 'end',
  className,
}) => {
  const [open, setOpen] = useState(false);
  const [coords, setCoords] = useState<{ top: number; left: number }>({ top: 0, left: 0 });
  const triggerRef = useRef<HTMLDivElement>(null);
  const menuRef = useRef<HTMLDivElement>(null);
  const MENU_WIDTH = 224;

  const updatePos = () => {
    const el = triggerRef.current;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const rawLeft = align === 'end' ? rect.left : rect.right - MENU_WIDTH;
    const clampedLeft = Math.min(Math.max(rawLeft, 12), window.innerWidth - MENU_WIDTH - 12);
    setCoords({ top: rect.bottom + 8, left: clampedLeft });
  };

  useLayoutEffect(() => {
    if (open) updatePos();
  }, [open]);

  useEffect(() => {
    if (!open) return;
    const onOutside = (e: MouseEvent) => {
      const target = e.target as Node;
      if (triggerRef.current?.contains(target) || menuRef.current?.contains(target)) return;
      setOpen(false);
    };
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setOpen(false);
    };
    document.addEventListener('mousedown', onOutside);
    window.addEventListener('keydown', onKey);
    window.addEventListener('scroll', updatePos, true);
    window.addEventListener('resize', updatePos);
    return () => {
      document.removeEventListener('mousedown', onOutside);
      window.removeEventListener('keydown', onKey);
      window.removeEventListener('scroll', updatePos, true);
      window.removeEventListener('resize', updatePos);
    };
  }, [open]);

  return (
    <div ref={triggerRef} className={cn('inline-flex', className)}>
      <div
        role="button"
        tabIndex={0}
        aria-haspopup="menu"
        aria-expanded={open}
        onClick={() => setOpen((o) => !o)}
        onKeyDown={(e) => {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            setOpen((o) => !o);
          }
        }}
        className="inline-flex cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring rounded-[var(--radius-control)]"
      >
        {trigger}
      </div>

      {open &&
        createPortal(
          <div
            ref={menuRef}
            role="menu"
            dir="rtl"
            style={{ position: 'fixed', top: coords.top, left: coords.left, width: `${MENU_WIDTH}px` }}
            className="glass-popover anim-popover-in z-[200] overflow-hidden"
          >
            {header && <div className="px-3.5 py-3 border-b border-border">{header}</div>}
            <div className="divide-y divide-border/60">
              {items.map((item) => (
                <button
                  key={item.id}
                  type="button"
                  role="menuitem"
                  onClick={() => {
                    item.onSelect();
                    setOpen(false);
                  }}
                  className={cn(
                    'w-full flex items-center gap-2.5 px-3.5 py-2.5 text-sm text-right transition-colors',
                    item.destructive
                      ? 'text-status-error hover:bg-status-error/10'
                      : 'text-foreground hover:bg-primary/15'
                  )}
                >
                  {item.icon && <span className="shrink-0 opacity-85">{item.icon}</span>}
                  <span className="truncate">{item.label}</span>
                </button>
              ))}
            </div>
          </div>,
          document.body
        )}
    </div>
  );
};

/* ---------- Tabs (segmented architectural or underline tab bar) ---------- */
export interface TabItem {
  id: string;
  label: string;
  icon?: React.ReactNode;
  count?: number | string;
  content: React.ReactNode;
}

export interface TabsProps {
  items: TabItem[];
  activeId: string;
  onChange: (id: string) => void;
  variant?: 'segmented' | 'underline';
  className?: string;
}

export const Tabs: React.FC<TabsProps> = ({
  items,
  activeId,
  onChange,
  variant = 'segmented',
  className,
}) => {
  const active = items.find((i) => i.id === activeId) ?? items[0];
  return (
    <div className={cn('space-y-5', className)}>
      <div
        role="tablist"
        className={cn(
          variant === 'segmented'
            ? 'inline-flex flex-wrap items-center gap-1 p-1 rounded-[var(--radius-control)] border border-border bg-secondary/45'
            : 'flex flex-wrap items-center gap-1 border-b border-border overflow-x-auto'
        )}
      >
        {items.map((item) => {
          const isActive = item.id === active?.id;
          return (
            <button
              key={item.id}
              type="button"
              role="tab"
              aria-selected={isActive}
              onClick={() => onChange(item.id)}
              className={cn(
                'inline-flex items-center gap-2 text-sm transition-all duration-150 whitespace-nowrap cursor-pointer',
                variant === 'segmented'
                  ? cn(
                      'px-4 py-2 rounded-[calc(var(--radius-control)*0.8)] border',
                      isActive
                        ? 'bg-background text-foreground font-bold border-primary/50 shadow-sm'
                        : 'border-transparent text-muted-foreground hover:text-foreground hover:bg-background/50 font-medium'
                    )
                  : cn(
                      'px-4 py-3 border-b-2 -mb-px font-medium',
                      isActive
                        ? 'border-primary text-foreground font-bold'
                        : 'border-transparent text-muted-foreground hover:text-foreground hover:border-border'
                    )
              )}
            >
              {item.icon && (
                <span className={cn('shrink-0', isActive ? 'text-primary' : 'text-muted-foreground')}>
                  {item.icon}
                </span>
              )}
              <span>{item.label}</span>
              {item.count !== undefined && (
                <span
                  dir="ltr"
                  className={cn(
                    'font-numeral text-[11px] px-1.5 py-0.5 rounded-[var(--radius-badge)] border leading-none',
                    isActive
                      ? 'bg-primary-subtle text-primary-subtle-foreground border-primary-border'
                      : 'bg-background/60 text-muted-foreground border-border'
                  )}
                >
                  {item.count}
                </span>
              )}
            </button>
          );
        })}
      </div>
      {active && (
        <div role="tabpanel" className="anim-fade-in">
          {active.content}
        </div>
      )}
    </div>
  );
};
