import type * as React from 'react';

/* ---------- context, motion, content ---------- */
export type Mode = 'conventional' | 'shariah';
export type Theme = 'light' | 'dark';
/** Shariah contract on the current screen. Decides wording (see Content rules). */
export type Contract = 'murabahah' | 'mudarabah';
export interface AmanahProviderProps {
  mode?: Mode; theme?: Theme; contract?: Contract;
  /** ISO code shown before amounts. Default 'MVR'. */
  currency?: string;
  /** Force reduced motion. Default: follows prefers-reduced-motion. */
  reducedMotion?: boolean;
  /** false (app root): writes data-mode, data-theme, data-motion on <html>. true: renders a scoped subtree (previews). 'context': wording only, no DOM. */
  scope?: boolean | 'context';
  children?: React.ReactNode;
}
export declare function AmanahProvider(props: AmanahProviderProps): React.ReactElement;
export declare function useAmanah(): { mode: Mode; contract: 'conventional' | Contract; reducedMotion: boolean; currency: string; t(key: CopyKey): string };
export type CopyKey = 'rate' | 'rateShort' | 'returnLabel' | 'returnEarned' | 'expectedReturn' | 'payment' | 'payments' | 'schedule' | 'nextPayment' | 'outstanding'
  | 'financing' | 'financingAmount' | 'principal' | 'invested' | 'received' | 'contractName' | `status_${Status}`;
/** Returns the banned patterns found in `text` for that context. Use in tests and dev builds. */
export declare function lintCopy(text: string, mode: Mode, contract?: Contract): string[];
export declare const motion: {
  spring: Record<'press' | 'snappy' | 'smooth' | 'number' | 'fill', { type: 'spring'; visualDuration: number; bounce: number }>;
  css: Record<'press' | 'snappy' | 'smooth' | 'number' | 'fill', { duration: number; easing: string }>;
  entry: { y: number; stagger: number }; press: number; hoverLift: number;
};

/* ---------- foundations ---------- */
export interface IconProps { name: string; size?: number; strokeWidth?: number; title?: string; className?: string }
export declare function Icon(props: IconProps): React.ReactElement | null;
export interface MoneyProps {
  value: number; currency?: string | null; decimals?: number; signed?: boolean; compact?: boolean;
  /** Roll to new values with the number spring. Default true. */
  roll?: boolean; className?: string; as?: React.ElementType;
}
export declare function Money(props: MoneyProps): React.ReactElement;

/* ---------- actions & forms ---------- */
export interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: 'primary' | 'secondary' | 'outline' | 'ghost' | 'danger' | 'icon';
  size?: 'sm' | 'md' | 'lg'; icon?: string; iconRight?: string; loading?: boolean; fullWidth?: boolean;
}
export declare const Button: React.ForwardRefExoticComponent<ButtonProps & React.RefAttributes<HTMLButtonElement>>;
export interface InputProps extends Omit<React.InputHTMLAttributes<HTMLInputElement>, 'size' | 'prefix'> {
  label?: React.ReactNode; hint?: React.ReactNode; error?: React.ReactNode; optional?: boolean;
  prefix?: React.ReactNode; suffix?: React.ReactNode; icon?: string; size?: 'sm' | 'md' | 'lg';
}
export declare const Input: React.ForwardRefExoticComponent<InputProps & React.RefAttributes<HTMLInputElement>>;
export interface SelectProps extends Omit<React.SelectHTMLAttributes<HTMLSelectElement>, 'size'> {
  label?: React.ReactNode; hint?: React.ReactNode; error?: React.ReactNode; optional?: boolean; placeholder?: string;
  options: Array<string | { value: string; label: string; disabled?: boolean }>; size?: 'sm' | 'md' | 'lg';
}
export declare const Select: React.ForwardRefExoticComponent<SelectProps & React.RefAttributes<HTMLSelectElement>>;

/* ---------- layout ---------- */
export interface CardProps extends React.HTMLAttributes<HTMLElement> {
  title?: React.ReactNode; subtitle?: React.ReactNode; actions?: React.ReactNode; icon?: string;
  interactive?: boolean; padding?: 'none' | 'sm' | 'md' | 'lg'; as?: React.ElementType;
}
export declare function Card(props: CardProps): React.ReactElement;
export interface StatCardProps {
  label: React.ReactNode; value: number | string; currency?: string; format?: 'money' | 'percent' | 'count'; decimals?: number;
  delta?: number | string; deltaLabel?: React.ReactNode; hint?: React.ReactNode; icon?: string; loading?: boolean; hero?: boolean;
}
export declare function StatCard(props: StatCardProps): React.ReactElement;
export interface StatGridProps { columns?: 2 | 3 | 4; children: React.ReactNode }
export declare function StatGrid(props: StatGridProps): React.ReactElement;
export interface PageHeaderProps {
  title: React.ReactNode; subtitle?: React.ReactNode; actions?: React.ReactNode;
  user?: { name: string; role: string; avatar?: string }; notifications?: number; back?: { label: string; href?: string; onClick?: () => void };
}
export declare function PageHeader(props: PageHeaderProps): React.ReactElement;
export interface NavItem { id: string; label: string; icon: string; href?: string; badge?: number }
export interface NavRailProps {
  role?: 'investor' | 'borrower' | 'admin'; items?: NavItem[]; footerItems?: NavItem[];
  value?: string; onChange?(id: string): void;
  /** auto: rail ≥768px, bottom bar below. */
  layout?: 'auto' | 'rail' | 'bar'; brand?: React.ReactNode;
}
export declare function NavRail(props: NavRailProps): React.ReactElement;
export declare const NAV: Record<'investor' | 'borrower' | 'admin' | 'footer', NavItem[]>;
export interface AppShellProps { nav: React.ReactNode; header?: React.ReactNode; children: React.ReactNode }
export declare function AppShell(props: AppShellProps): React.ReactElement;
export declare function Stagger(props: { children: React.ReactNode; delay?: number; className?: string; as?: React.ElementType }): React.ReactElement;

/* ---------- data ---------- */
export interface TableColumn<R> {
  key: string; header: React.ReactNode; sortable?: boolean; numeric?: boolean; align?: 'left' | 'right' | 'center'; width?: number | string;
  render?(row: R): React.ReactNode; sortValue?(row: R): string | number;
}
export interface TableProps<R> {
  columns: TableColumn<R>[]; rows: R[]; rowKey?: keyof R | ((row: R, i: number) => React.Key);
  title?: React.ReactNode; subtitle?: React.ReactNode; toolbar?: React.ReactNode;
  searchable?: boolean; searchPlaceholder?: string; onSearch?(q: string): void;
  /** Active filter count; 0 shows the Filters pill without a count. */
  filters?: number; onFiltersClick?(): void;
  selectable?: boolean; selected?: React.Key[]; onSelectionChange?(keys: React.Key[]): void;
  sort?: { key: string; dir: 'asc' | 'desc' } | null; defaultSort?: { key: string; dir: 'asc' | 'desc' }; onSortChange?(s: { key: string; dir: 'asc' | 'desc' } | null): void;
  onRowClick?(row: R): void; rowActions?(row: R): React.ReactNode;
  loading?: boolean; loadingRows?: number; emptyState?: React.ReactNode; density?: 'roomy' | 'compact'; bare?: boolean;
}
export declare function Table<R>(props: TableProps<R>): React.ReactElement;
export type Status = 'completed' | 'pending' | 'failed' | 'under_review' | 'overdue' | 'due_soon' | 'funded' | 'repaying' | 'draft' | 'closed';
export interface StatusBadgeProps { status: Status; label?: string; size?: 'sm' | 'md' }
export declare function StatusBadge(props: StatusBadgeProps): React.ReactElement;
export type Grade = 'A' | 'B' | 'C' | 'D' | 'E';
export interface RiskGradeProps { grade: Grade; size?: 'sm' | 'md' | 'lg'; showLabel?: boolean }
export declare function RiskGrade(props: RiskGradeProps): React.ReactElement;
export interface RiskExplanationProps {
  grade: Grade; summary?: React.ReactNode; updated?: string;
  factors: Array<{ label: string; value: React.ReactNode; impact?: 'positive' | 'neutral' | 'negative'; note?: string }>;
}
export declare function RiskExplanation(props: RiskExplanationProps): React.ReactElement;

/* ---------- progress ---------- */
export interface FundingRingProps { raised: number; target: number; currency?: string; size?: number; stroke?: number; label?: string; daysLeft?: number; investors?: number }
export declare function FundingRing(props: FundingRingProps): React.ReactElement;
export interface ProgressBarProps { value: number; max?: number; label?: React.ReactNode; valueLabel?: React.ReactNode; showValue?: boolean; tone?: 'accent' | 'success' | 'warning'; size?: 'sm' | 'md' | 'lg' }
export declare function ProgressBar(props: ProgressBarProps): React.ReactElement;
export interface StepperProps { steps: Array<{ label: string; description?: string }>; current: number; orientation?: 'horizontal' | 'vertical' }
export declare function Stepper(props: StepperProps): React.ReactElement;
export interface SkeletonProps { width?: number | string; height?: number; radius?: number; circle?: boolean; lines?: number; gap?: number }
export declare function Skeleton(props: SkeletonProps): React.ReactElement;

/* ---------- navigation ---------- */
export interface TabsProps {
  items: Array<{ id: string; label: React.ReactNode; count?: number; icon?: string; disabled?: boolean }>;
  value?: string; defaultValue?: string; onChange?(id: string): void;
  variant?: 'underline' | 'segmented'; size?: 'sm' | 'md'; 'aria-label'?: string;
}
export declare function Tabs(props: TabsProps): React.ReactElement;

/* ---------- overlays & feedback ---------- */
export interface ModalProps { open: boolean; onClose(): void; title: React.ReactNode; description?: React.ReactNode; footer?: React.ReactNode; size?: 'sm' | 'md' | 'lg'; origin?: { x: number; y: number }; children?: React.ReactNode }
export declare function Modal(props: ModalProps): React.ReactElement | null;
export interface SheetProps { open: boolean; onClose(): void; title: React.ReactNode; description?: React.ReactNode; footer?: React.ReactNode; side?: 'right' | 'bottom'; children?: React.ReactNode }
export declare function Sheet(props: SheetProps): React.ReactElement | null;
export interface ToastProps { tone?: 'success' | 'info' | 'warning' | 'danger'; title: React.ReactNode; description?: React.ReactNode; action?: React.ReactNode; onDismiss?(): void }
export declare function Toast(props: ToastProps): React.ReactElement;
export declare function ToastProvider(props: { children: React.ReactNode; duration?: number }): React.ReactElement;
export declare function useToast(): { toast(t: ToastProps & { duration?: number }): string; dismiss(id: string): void };
export interface AlertProps { tone?: 'info' | 'success' | 'warning' | 'danger' | 'accent'; title?: React.ReactNode; action?: React.ReactNode; onDismiss?(): void; variant?: 'inline' | 'banner'; icon?: string; children?: React.ReactNode }
export declare function Alert(props: AlertProps): React.ReactElement;
export declare function Banner(props: AlertProps): React.ReactElement;
export interface EmptyStateProps { icon?: string; title: React.ReactNode; description?: React.ReactNode; action?: React.ReactNode; compact?: boolean }
export declare function EmptyState(props: EmptyStateProps): React.ReactElement;

/* ---------- charts ---------- */
export interface ChartFrameProps {
  title?: React.ReactNode; subtitle?: React.ReactNode; actions?: React.ReactNode;
  legend?: Array<{ label: string; color?: string; opacity?: number; pattern?: boolean }>;
  /** Supplying a table adds a Chart / Table toggle: the accessible alternative. */
  table?: { columns: TableColumn<any>[]; rows: any[] }; footer?: React.ReactNode; height?: number; children: React.ReactNode;
}
export declare function ChartFrame(props: ChartFrameProps): React.ReactElement;
export interface DonutChartProps { data: Array<{ label: string; value: number; color?: string }>; size?: number; thickness?: number; centerLabel?: React.ReactNode; centerValue?: React.ReactNode; formatValue?(v: number): string; showLegend?: boolean }
export declare function DonutChart(props: DonutChartProps): React.ReactElement;
export interface HorizontalBarChartProps { data: Array<{ label: string; value: number; grade?: Grade; color?: string }>; max?: number; highlight?: number; barHeight?: number; formatValue?(v: number): string }
export declare function HorizontalBarChart(props: HorizontalBarChartProps): React.ReactElement;
export interface SchedulePoint { label: string; date?: string; principal: number; profit: number; status: 'paid' | 'due' | 'upcoming' | 'projected' | 'overdue' }
export interface RepaymentScheduleChartProps { data: SchedulePoint[]; height?: number; reference?: number; referenceLabel?: string; highlightIndex?: number; barWidth?: number; formatValue?(v: number): string }
export declare function RepaymentScheduleChart(props: RepaymentScheduleChartProps): React.ReactElement;

declare global {
  interface Window {
    Amanah: {
      AmanahProvider: typeof AmanahProvider; useAmanah: typeof useAmanah; lintCopy: typeof lintCopy; motion: typeof motion;
      Icon: typeof Icon; Money: typeof Money; Button: typeof Button; Input: typeof Input; Select: typeof Select; Card: typeof Card;
      StatCard: typeof StatCard; StatGrid: typeof StatGrid; Table: typeof Table; StatusBadge: typeof StatusBadge; RiskGrade: typeof RiskGrade;
      RiskExplanation: typeof RiskExplanation; FundingRing: typeof FundingRing; ProgressBar: typeof ProgressBar; Stepper: typeof Stepper;
      Tabs: typeof Tabs; Modal: typeof Modal; Sheet: typeof Sheet; Toast: typeof Toast; ToastProvider: typeof ToastProvider; useToast: typeof useToast;
      EmptyState: typeof EmptyState; Skeleton: typeof Skeleton; Alert: typeof Alert; Banner: typeof Banner; ChartFrame: typeof ChartFrame;
      DonutChart: typeof DonutChart; HorizontalBarChart: typeof HorizontalBarChart; RepaymentScheduleChart: typeof RepaymentScheduleChart;
      NavRail: typeof NavRail; NAV: typeof NAV; PageHeader: typeof PageHeader; AppShell: typeof AppShell; Stagger: typeof Stagger;
    };
  }
}
