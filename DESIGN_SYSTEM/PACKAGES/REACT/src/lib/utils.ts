import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs));
}

export interface AccentPreset {
  id: string;
  label: string;
  hex: string;
  light: { primary: string; hover: string; subtle: string; subtleFg: string; border: string };
  dark: { primary: string; hover: string; subtle: string; subtleFg: string; border: string };
}

export const ACCENT_PRESETS: AccentPreset[] = [
  {
    id: 'magenta',
    label: 'ماجنتا سايبر',
    hex: '#ff167b',
    light: { primary: '333 86% 47%', hover: '333 88% 41%', subtle: '333 82% 94%', subtleFg: '333 86% 36%', border: '333 70% 74%' },
    dark: { primary: '334 100% 54%', hover: '334 100% 59%', subtle: '334 72% 16%', subtleFg: '336 86% 76%', border: '336 56% 39%' },
  },
  {
    id: 'cyan',
    label: 'سماوي كهربائي',
    hex: '#0284c7',
    light: { primary: '201 97% 34%', hover: '201 97% 28%', subtle: '201 80% 92%', subtleFg: '201 95% 26%', border: '201 66% 72%' },
    dark: { primary: '200 91% 52%', hover: '200 91% 58%', subtle: '202 68% 15%', subtleFg: '200 90% 76%', border: '200 60% 36%' },
  },
  {
    id: 'blue',
    label: 'أزرق ملكي',
    hex: '#2563eb',
    light: { primary: '221 83% 53%', hover: '221 83% 46%', subtle: '221 90% 94%', subtleFg: '221 83% 38%', border: '221 72% 78%' },
    dark: { primary: '217 95% 58%', hover: '217 95% 64%', subtle: '217 65% 18%', subtleFg: '217 92% 80%', border: '217 55% 38%' },
  },
  {
    id: 'indigo',
    label: 'نيلي عميق',
    hex: '#4f46e5',
    light: { primary: '243 75% 59%', hover: '243 75% 51%', subtle: '243 85% 95%', subtleFg: '243 75% 42%', border: '243 65% 80%' },
    dark: { primary: '243 82% 66%', hover: '243 82% 72%', subtle: '243 52% 19%', subtleFg: '243 90% 84%', border: '243 48% 40%' },
  },
  {
    id: 'violet',
    label: 'بنفسجي',
    hex: '#7c3aed',
    light: { primary: '262 83% 58%', hover: '262 83% 50%', subtle: '262 90% 95%', subtleFg: '262 83% 40%', border: '262 72% 80%' },
    dark: { primary: '262 86% 65%', hover: '262 86% 71%', subtle: '262 55% 19%', subtleFg: '262 90% 84%', border: '262 50% 40%' },
  },
  {
    id: 'emerald',
    label: 'زمردي',
    hex: '#059669',
    light: { primary: '160 84% 30%', hover: '160 84% 25%', subtle: '158 76% 93%', subtleFg: '160 84% 22%', border: '158 56% 72%' },
    dark: { primary: '158 72% 44%', hover: '158 72% 50%', subtle: '158 48% 16%', subtleFg: '158 76% 78%', border: '158 44% 34%' },
  },
  {
    id: 'amber',
    label: 'كهرماني',
    hex: '#d97706',
    light: { primary: '32 95% 44%', hover: '32 95% 37%', subtle: '45 93% 93%', subtleFg: '30 90% 30%', border: '40 82% 72%' },
    dark: { primary: '38 92% 52%', hover: '38 92% 58%', subtle: '38 50% 16%', subtleFg: '42 94% 78%', border: '38 46% 36%' },
  },
];

export function applyAccentPreset(preset: AccentPreset, isDark: boolean) {
  const root = document.documentElement;
  const p = isDark ? preset.dark : preset.light;
  root.style.setProperty('--primary', p.primary);
  root.style.setProperty('--primary-hover', p.hover);
  root.style.setProperty('--primary-subtle', p.subtle);
  root.style.setProperty('--primary-subtle-foreground', p.subtleFg);
  root.style.setProperty('--primary-border', p.border);
  root.style.setProperty('--ring', p.primary);
  root.style.setProperty('--chart-1', p.primary);
}
