/* Component API reference from the Amanah P2P design system (Claude Design).
   It describes the props of every designed component. Build the real components in
   web/resources/js/components to match these names and props. This file is a reference only:
   don't import it, and don't add the design tool's window.Amanah globals to the app. */
import type * as React from 'react';

type Node = React.ReactNode;
export type Mode = 'conventional' | 'shariah';
export type Tone = 'success' | 'warning' | 'danger' | 'info' | 'neutral';
export type Contract = 'conventional' | 'murabahah' | 'mudarabah';
export type Grade = 'A' | 'B' | 'C' | 'D' | 'E';
export type Status = 'draft' | 'pending' | 'under-review' | 'verified' | 'live' | 'funded' | 'paid' | 'due' | 'late' | 'rejected' | 'failed' | 'defaulted';

/* Foundations */
export interface ModeScopeProps { mode?: Mode; appearance?: 'light' | 'dark'; as?: keyof JSX.IntrinsicElements; className?: string; style?: React.CSSProperties; children?: Node }
export declare function ModeScope(props: ModeScopeProps): React.ReactElement;
export interface IconProps { name: string; size?: 16 | 20 | 24 | number; weight?: 'regular' | 'bold'; label?: string; className?: string }
export declare function Icon(props: IconProps): React.ReactElement;
export interface MoneyProps { value: number; /** fit (PB-62 review): scales with its container, as in StatCard. */ size?: 'figure' | 'figure-lg' | 'figure-xl' | 'fit'; code?: string; decimals?: number; sign?: boolean; className?: string }
export declare function Money(props: MoneyProps): React.ReactElement;
export declare function KhatamIcon(props: { size?: number; className?: string }): React.ReactElement;
export declare function MotifTexture(props: { size?: number; className?: string }): React.ReactElement;
export declare function WaveTexture(props: { size?: number; className?: string }): React.ReactElement;
export interface BackgroundPatternProps { fade?: boolean | 'down'; className?: string }
export declare function BackgroundPattern(props: BackgroundPatternProps): React.ReactElement;
/** Platform mode state: starts from `initial` or the page theme, follows later page-theme changes. */
export declare function usePlatformMode(initial?: Mode): [Mode, (m: Mode) => void];

/* Actions */
export interface ButtonProps extends Omit<React.ButtonHTMLAttributes<HTMLButtonElement>, 'children'> { variant?: 'primary' | 'secondary' | 'ghost' | 'danger' | 'link'; size?: 'sm' | 'md' | 'lg'; iconLeft?: string; iconRight?: string; icon?: string; loading?: boolean; /** PB-62: a long label may wrap onto a second line on narrow screens. */ wrap?: boolean; children?: Node }
export declare function Button(props: ButtonProps): React.ReactElement;
export interface ButtonGroupProps { options: (string | { value: string; label: Node; icon?: string })[]; value?: string; onChange?: (v: string) => void; size?: 'sm' | 'md'; 'aria-label': string }
export declare function ButtonGroup(props: ButtonGroupProps): React.ReactElement;
export interface SplitButtonProps { presets?: number[]; value?: number; onChange?: (v: number) => void; onAction?: (amount: number) => void; disabled?: boolean; label?: (amount: number) => string }
export declare function SplitButton(props: SplitButtonProps): React.ReactElement;
export interface SpinnerProps { size?: number; label?: string }
export declare function Spinner(props: SpinnerProps): React.ReactElement;

/* Forms */
export interface FieldProps { label?: Node; htmlFor?: string; required?: boolean; optional?: boolean; helper?: Node; error?: Node; children: Node }
export declare function Field(props: FieldProps): React.ReactElement;
/** `figures` (PB-57): numbers in IBM Plex Mono with tabular digits. */
export interface TextInputProps extends Omit<React.InputHTMLAttributes<HTMLInputElement>, 'size' | 'prefix'> { size?: 'sm' | 'md' | 'lg'; prefix?: Node; suffix?: Node; icon?: string; invalid?: boolean; inputClassName?: string; figures?: boolean }
export declare function TextInput(props: TextInputProps): React.ReactElement;
export interface TextareaProps extends React.TextareaHTMLAttributes<HTMLTextAreaElement> { invalid?: boolean; maxLength?: number }
export declare function Textarea(props: TextareaProps): React.ReactElement;
export interface SelectProps { options: { value: string; label: Node }[]; value?: string; defaultValue?: string; onChange?: (v: string) => void; placeholder?: string; size?: 'sm' | 'md' | 'lg'; disabled?: boolean; invalid?: boolean }
export declare function Select(props: SelectProps): React.ReactElement;
export interface ComboboxProps { options: { value: string; label: string; icon?: string }[]; defaultValue?: string; placeholder?: string; emptyText?: string; defaultOpen?: boolean }
export declare function Combobox(props: ComboboxProps): React.ReactElement;
export interface CheckboxProps { label?: Node; description?: Node; checked?: boolean; defaultChecked?: boolean; indeterminate?: boolean; disabled?: boolean; invalid?: boolean; onChange?: (checked: boolean) => void }
export declare function Checkbox(props: CheckboxProps): React.ReactElement;
export interface RadioGroupProps { options: { value: string; label: Node; description?: Node; disabled?: boolean }[]; value?: string; defaultValue?: string; onChange?: (v: string) => void; orientation?: 'vertical' | 'horizontal'; disabled?: boolean; name?: string; 'aria-label'?: string }
export declare function RadioGroup(props: RadioGroupProps): React.ReactElement;
export interface SwitchProps { label?: Node; description?: Node; checked?: boolean; defaultChecked?: boolean; onChange?: (on: boolean) => void; disabled?: boolean; shariah?: boolean }
export declare function Switch(props: SwitchProps): React.ReactElement;
export interface MoneyInputProps extends Omit<TextInputProps, 'value' | 'defaultValue'> { value?: number | string; defaultValue?: number | string; onValueChange?: (amount: number) => void }
export declare function MoneyInput(props: MoneyInputProps): React.ReactElement;
/** PB-57: a whole number (count, years): figure font, numeric keyboard, digits only; onChange gets the digits as text. */
export interface CountInputProps extends Omit<TextInputProps, 'onChange'> { id: string; label?: Node; hint?: Node; error?: Node; onChange?: (digits: string) => void; controlClassName?: string }
export declare function CountInput(props: CountInputProps): React.ReactElement;
export declare function PercentInput(props: TextInputProps): React.ReactElement;
export declare function PhoneInput(props: TextInputProps): React.ReactElement;
export declare function NationalIdInput(props: TextInputProps): React.ReactElement;
export interface DatePickerProps { defaultValue?: string; min?: string; defaultOpen?: boolean; placeholder?: string }
export declare function DatePicker(props: DatePickerProps): React.ReactElement;
export interface FileDropzoneProps { files?: { name: string; size: number; progress: number; error?: string }[]; accept?: string; maxBytes?: number; hint?: string; disabled?: boolean; error?: Node }
export declare function FileDropzone(props: FileDropzoneProps): React.ReactElement;
export interface RadioCardsProps { options: { value: string; label: Node; description?: Node; icon?: string; badge?: Node; disabled?: boolean; wrap?: (card: React.ReactElement) => React.ReactElement }[]; value?: string; defaultValue?: string; onChange?: (v: string) => void; columns?: number; 'aria-label'?: string }
export declare function RadioCards(props: RadioCardsProps): React.ReactElement;
export declare function RolePicker(props: { defaultValue?: 'investor' | 'borrower' }): React.ReactElement;
export declare function ContractTypePicker(props: { defaultValue?: Contract; value?: Contract; onChange?: (c: Contract) => void }): React.ReactElement;

/* Feedback */
export interface AlertProps { tone?: Exclude<Tone, 'neutral'>; title?: Node; children?: Node; action?: Node; onDismiss?: () => void }
export declare function Alert(props: AlertProps): React.ReactElement;
export interface ToastProps { tone?: Tone; title: Node; children?: Node; action?: Node; onClose?: () => void; duration?: number }
export declare function Toast(props: ToastProps): React.ReactElement;
export declare function Toaster(props: { toasts: (ToastProps & { id: string | number })[]; onDismiss: (id: string | number) => void; inline?: boolean }): React.ReactElement;
export declare function useToasts(): { toasts: (ToastProps & { id: string })[]; push: (t: ToastProps) => void; dismiss: (id: string) => void };
export interface EmptyStateProps { kind?: 'campaigns' | 'documents' | 'queue' | 'search'; title: Node; children?: Node; action?: Node; banded?: boolean; compact?: boolean }
export declare function EmptyState(props: EmptyStateProps): React.ReactElement;
export interface SkeletonProps { width?: number | string; height?: number; radius?: 'xs' | 'sm' | 'md' | 'lg' | 'xl'; circle?: boolean; delay?: number }
export declare function Skeleton(props: SkeletonProps): React.ReactElement;
export interface DialogProps { open: boolean; onClose?: () => void; title: Node; description?: Node; children?: Node; footer?: Node; size?: 'sm' | 'md' | 'lg' }
export declare function Dialog(props: DialogProps): React.ReactElement | null;
export interface ConfirmDialogProps { open: boolean; onClose: () => void; onConfirm: () => void; title: Node; amount?: number; rows?: [Node, Node][]; consequence?: Node; confirmLabel?: string; tone?: 'primary' | 'danger'; loading?: boolean; simulated?: boolean; ack?: Node }
export declare function ConfirmDialog(props: ConfirmDialogProps): React.ReactElement | null;
export interface DrawerProps { open: boolean; onClose: () => void; title?: Node; side?: 'left' | 'right'; width?: number; children?: Node; footer?: Node }
export declare function Drawer(props: DrawerProps): React.ReactElement | null;

/* Data display */
export interface BadgeProps { tone?: Tone; icon?: string; size?: 'sm' | 'md'; children?: Node }
export declare function Badge(props: BadgeProps): React.ReactElement;
export declare function StatusBadge(props: { status: Status; size?: 'sm' | 'md'; children?: Node }): React.ReactElement;
export declare function ShariahBadge(props: { size?: 'sm' | 'md'; label?: string }): React.ReactElement;
export declare function ContractBadge(props: { type: Contract; size?: 'sm' | 'md' }): React.ReactElement;
export declare function AIScoredBadge(props: { size?: 'sm' | 'md' }): React.ReactElement;
export declare function RoleBadge(props: { role: 'investor' | 'borrower' | 'admin'; size?: 'sm' | 'md' }): React.ReactElement;
export interface RiskGradeProps { grade: Grade; variant?: 'solid' | 'tinted'; size?: 'sm' | 'md' | 'lg'; tooltip?: boolean }
export declare function RiskGrade(props: RiskGradeProps): React.ReactElement;
/** PB-17: `title` names the pending state ("Not yet scored"); `children` go under it (the explanation, PB-26). */
/** PB-26: `heading` replaces "Grade B: Low risk" (e.g. "Owner risk (model): B"), `meaning` the grade's meaning ("Low owner risk"), `probabilityLabel` the "Estimated chance of missed repayments" wording. */
export interface RiskGradeCardProps { grade?: Grade; probability?: number; sentence?: Node; model?: string; state?: 'ready' | 'scoring' | 'pending'; title?: Node; heading?: Node; meaning?: string; probabilityLabel?: string; children?: Node }
export declare function RiskGradeCard(props: RiskGradeCardProps): React.ReactElement;
export interface ProgressBarProps { value: number; max?: number; label: string; size?: 'sm' | 'md' | 'lg'; showValue?: boolean; tone?: Tone }
export declare function ProgressBar(props: ProgressBarProps): React.ReactElement;
/** PB-62 review: the card is a size container and its figure scales to fit (15–40 px); `value` null shows an em dash. Lay several out with StatGrid (1 per row below 28rem, 2 across, 4 from 48rem of its own width; PB-37/38). */
export interface StatCardProps { label: Node; value: number | null; format?: 'money' | 'pct' | 'count'; delta?: number; deltaLabel?: Node; icon?: string; spark?: Node }
export declare function StatCard(props: StatCardProps): React.ReactElement;
export declare function StatGrid(props: { children: Node }): React.ReactElement;
export interface WalletCardProps { available: number; held: number; transactions?: { title: Node; date: string; amount: number }[]; onTopUp?: () => void; onWithdraw?: () => void }
export declare function WalletCard(props: WalletCardProps): React.ReactElement;
/** PB-16: `business` is the SME's name (left out for an individual borrower); `rate` is the figure ("8.5%", "7.5%", "60 : 40") and `rateUnit` the line under it ("a year", "in total", "investors : business"). */
export interface CampaignCardProps { name: string; business?: string; sector: string; purpose: string; contract?: Contract; grade?: Grade; amount: number; raised: number; tenure: number; rate: string; rateUnit?: string; investors: number; daysLeft: number; status?: Status; href?: string; state?: 'loading' }
export declare function CampaignCard(props: CampaignCardProps): React.ReactElement;
/** PB-16: pages of a long list; `page` is the server's paginator props, links keep the filters. */
export interface PaginationProps { page: { current_page: number; last_page: number; total: number; from: number | null; to: number | null; prev_url: string | null; next_url: string | null; pages: { label: string; url: string | null; active: boolean }[] }; only?: string[]; noun?: [string, string] }
export declare function Pagination(props: PaginationProps): React.ReactElement | null;
/** PB-16 review: a two-handle range slider (Radix Slider) along a list of `steps`; `value` and `onCommit` are positions, committed on release ('pointer') or after key presses ('keyboard'). */
export interface RangeSliderProps { id?: string; label: Node; steps: number[]; value: [number, number]; onCommit: (positions: [number, number], how: 'pointer' | 'keyboard') => void; className?: string }
export declare function RangeSlider(props: RangeSliderProps): React.ReactElement;
/** PB-17: tells a borrower what investors see about them on the campaign page. */
export declare function DisclosureNotice(props: { notice: { title: string; body: string[] } | null }): React.ReactElement | null;
export interface DataTableColumn<R> { key: string; label: Node; align?: 'right'; mono?: boolean; sortable?: boolean; sortValue?: (row: R) => string | number; render?: (row: R) => Node }
export interface DataTableProps<R extends { id: string | number }> { columns: DataTableColumn<R>[]; rows: R[]; selectable?: boolean; pageSize?: number; density?: 'comfortable' | 'compact'; caption?: string; empty?: Node; loading?: boolean; forceStack?: boolean }
export declare function DataTable<R extends { id: string | number }>(props: DataTableProps<R>): React.ReactElement;
export interface DescriptionListProps { items: [Node, Node, boolean?][]; columns?: number }
export declare function DescriptionList(props: DescriptionListProps): React.ReactElement;
/** PB-34: one row per instalment or (Mudarabah) planned capital return. `stateLabel` is worded by the server ("Due today", "3 days late", "Planned date passed, awaiting business report"); 'upcoming' is a date still ahead and 'awaiting' a passed Mudarabah date, which is never 'late'. Shows `limit` rows from the next unpaid one, with "Show all". */
export interface RepaymentTimelineProps { items: { id?: string | number; label: Node; state: 'paid' | 'due' | 'upcoming' | 'late' | 'awaiting' | 'review' | 'closed'; stateLabel: Node; amount: number | string }[]; limit?: number; label?: string }
export declare function RepaymentTimeline(props: RepaymentTimelineProps): React.ReactElement;
/** PB-29: a Mudarabah's business reports, one row each: period, result (profit or loss), capital returned, status and what the decision did. Labels come from the server, never debt words. `yours` shows an investor's own part of each approved report instead of the whole outcome. */
export interface BusinessReportTableProps { reports: { id: number; periodLabel: string; plannedDateLabel: string; resultLabel: string; result: string; capitalReturned: string; status: 'submitted' | 'approved' | 'rejected'; statusLabel: string; causeLabel?: string | null; reason?: string | null; outcome: [string, string][]; yours?: { capital: string; restored: string; profit: string; loss: string } | null }[]; yours?: boolean; caption?: string }
export declare function BusinessReportTable(props: BusinessReportTableProps): React.ReactElement;
/** variant 'nav' (PB-53): the wizard's progress bar; `current` is the step on screen and a step with `href` is a link. */
export interface OnboardingStepperProps { steps: { title: Node; description?: Node; done?: boolean; href?: string | null; actionLabel?: Node }[]; current?: number; orientation?: 'horizontal' | 'vertical'; variant?: 'checklist' | 'nav' }
export declare function OnboardingStepper(props: OnboardingStepperProps): React.ReactElement;
export interface DocumentRowProps { title?: Node; name: string; type?: 'pdf' | 'jpg' | 'png'; size: string; uploaded: string; status?: Status; href?: string; onView?: () => void; reason?: Node; action?: Node }
export declare function DocumentRow(props: DocumentRowProps): React.ReactElement;
/** PB-53: one fixed onboarding document slot; empty shows an upload box, filled shows the file with View and Replace. */
export interface DocumentSlotProps { slot: { type: string; label: string; description: string; document: { id: number; original_name: string; size_bytes: number; status: Status | 'approved'; rejection_reason?: string | null; uploaded_at: string; url: string } | null }; uploadUrl: string; maxBytes?: number; tooLargeMessage?: string; locked?: boolean }
export declare function DocumentSlot(props: DocumentSlotProps): React.ReactElement;
/** PB-53: the frame of every onboarding wizard step: steps, content, Back and Continue (or `actions`). */
export interface OnboardingFrameProps { wizard: { steps: { key: string; title: string; done: boolean; href: string | null }[]; step: string; backUrl: string | null; nextUrl: string | null; locked: boolean; role: 'borrower' | 'investor' }; onSubmit?: (e: React.FormEvent) => void; processing?: boolean; continueLabel?: Node; actions?: Node; children?: Node }
export declare function OnboardingFrame(props: OnboardingFrameProps): React.ReactElement;
export interface AvatarProps { name: string; size?: number }
export declare function Avatar(props: AvatarProps): React.ReactElement;

/* Navigation & overlays */
/** `disabled` (PB-17 review) keeps the trigger mounted but never opens: the expanded sidebar's items. */
export interface TooltipProps { content: Node; children: React.ReactElement; side?: 'top' | 'bottom' | 'right'; defaultOpen?: boolean; disabled?: boolean }
export declare function Tooltip(props: TooltipProps): React.ReactElement;
export declare function Term(props: { definition: Node; children: Node; defaultOpen?: boolean }): React.ReactElement;
export interface PopoverProps { trigger: React.ReactElement; children: Node; defaultOpen?: boolean; align?: 'start' | 'end'; width?: number }
export declare function Popover(props: PopoverProps): React.ReactElement;
export type MenuItem = '-' | { heading: Node } | { icon?: string; label: Node; onSelect?: () => void; shortcut?: string; danger?: boolean; disabled?: boolean };
export interface DropdownMenuProps { trigger: React.ReactElement; items: MenuItem[]; defaultOpen?: boolean; align?: 'start' | 'end' }
export declare function DropdownMenu(props: DropdownMenuProps): React.ReactElement;
export interface TabsProps { tabs: { value: string; label: Node; count?: number }[]; defaultValue?: string; onChange?: (v: string) => void; children?: Node | ((active: string) => Node) }
export declare function Tabs(props: TabsProps): React.ReactElement;
export interface BreadcrumbsProps { items: { label: Node; href?: string }[] }
export declare function Breadcrumbs(props: BreadcrumbsProps): React.ReactElement;
/** PB-54: the shared search-and-filter bar every list uses. Server side: App\Support\ListFilters. */
export interface ListFiltersProps { filters?: Record<string, string>; fields?: { name: string; label: Node; allLabel: string; options: { value: string; label: Node }[] }[]; only?: string[]; searchLabel?: Node; searchPlaceholder?: string; resultCount?: number; resultNoun?: [string, string] }
export declare function ListFilters(props: ListFiltersProps): React.ReactElement;
export interface AccordionProps { items: { q: Node; a: Node }[]; defaultOpen?: number[] }
export declare function Accordion(props: AccordionProps): React.ReactElement;
export interface NavGroup { label?: string; items: { icon: string; label: string; active?: boolean; count?: number }[] }
/** PB-17 review: `footer` (the theme toggle) shares the bottom row with the icon-only collapse button and moves with Motion layout animations when collapsing. */
export interface SidebarProps { portal?: 'Investor' | 'Borrower' | 'Admin'; groups?: NavGroup[]; collapsed?: boolean; footer?: Node; onNavigate?: (item: NavGroup['items'][number]) => void; collapsible?: boolean; onToggleCollapse?: () => void }
export interface ModeSwitchProps { mode?: Mode; onChange?: (m: Mode) => void; label?: string }
export declare function ModeSwitch(props: ModeSwitchProps): React.ReactElement;
/** PB-55, PB-57: icon-only light/dark sliding switch (role="switch", "Dark theme"); `vertical` for the collapsed sidebar; `save={false}` in the design preview. */
export interface ThemeToggleProps { vertical?: boolean; save?: boolean }
export declare function ThemeToggle(props: ThemeToggleProps): React.ReactElement;
export declare function Sidebar(props: SidebarProps): React.ReactElement;
export interface TopBarProps { title: Node; breadcrumb?: Node; shariahOn?: boolean; mode?: Mode; onModeChange?: (m: Mode) => void; unread?: number; user?: { name: string; role: string }; search?: boolean; onMenu?: () => void }
export declare function TopBar(props: TopBarProps): React.ReactElement;
export interface MobileNavProps { open: boolean; onClose: () => void; portal?: SidebarProps['portal']; groups?: NavGroup[]; footer?: Node }
export declare function MobileNav(props: MobileNavProps): React.ReactElement | null;

/* Signature */
/**
 * PB-26: `effect` is the factor's signed share of this score's movement in percent (positive raises
 * the risk), not percentage points of probability: SHAP works in log-odds before calibration, so
 * points can't be worked out honestly (docs/decisions.md, 29 Nov 2026). `phrase` is the plain
 * sentence (borrower and admin only). `considered` lists factors with their neutral description and
 * no direction (a borrower's housing). `scaleLabel` captions the bars.
 */
/** PB-26 review: each row is a label next to its own bar track (labels wrap, never over the bars), on a symmetric axis around a centred zero line, max-w-2xl. Every bar ends in a caption, "raises · 34%", or only "raises" with `shares` false (investors). `value` (admins) is shown under the label. `scoring` shows the loading skeleton. */
export interface RiskExplanationProps { factors?: { label: string; effect: number; direction: 'raises' | 'lowers'; phrase?: string; value?: string | null }[]; considered?: { label: string; phrase: string }[]; summary?: Node; model?: string; state?: 'ready' | 'scoring' | 'pending' | 'failed'; shares?: boolean; onRetry?: () => void; retrying?: boolean; howHref?: string; scaleLabel?: string }
export declare function RiskExplanation(props: RiskExplanationProps): React.ReactElement;
/** PB-61: the rule-based business health check, "Business health (rules): 4 of 6 checks passed", one row per check with a Pass / Warning / Flag badge and its sentence. */
export interface HealthCheckListProps { label: string; summary: string; description?: Node; checks: { key: string; label: string; result: 'pass' | 'warning' | 'flag'; sentence: string }[] }
export declare function HealthCheckList(props: HealthCheckListProps): React.ReactElement;
/** PB-26 / PB-61: a request's RiskGradeCard + RiskExplanation, the business caveat and (admin) advisory note, threshold badge and out-of-range flags, then the HealthCheckList. Props are RiskPresenter's output for one audience. `poll` is useScorePolling's result: "Scoring…" with the skeleton while polling, "Still scoring — check back shortly" after its timeout; the arriving grade fades in and is announced in a polite live region ("Risk grade ready: C"). */
export interface RiskAssessmentProps { risk: { state: 'ready' | 'pending' | 'failed'; label: string; grade?: Grade | null; meaning?: string | null; description?: string; model?: string | null; caveat?: string | null; factors: RiskExplanationProps['factors']; considered: RiskExplanationProps['considered']; probability?: number; probabilityLabel?: string; threshold?: string; flagged?: boolean; advisory?: string; outOfRange?: { label: string; value: string; reason: string }[] | null; error?: string | null; queued?: boolean; shares?: boolean }; health?: HealthCheckListProps | null; onRetry?: () => void; retrying?: boolean; poll?: { polling: boolean; timedOut: boolean } }
export declare function RiskAssessment(props: RiskAssessmentProps): React.ReactElement;

/* Charts */
export interface ChartFrameProps { title: Node; takeaway: Node; legend?: { label: string; color: string; dashed?: boolean; line?: boolean }[]; table?: { columns: Node[]; rows: Node[][] }; actions?: Node; children: Node }
export declare function ChartFrame(props: ChartFrameProps): React.ReactElement;
/** PB-17 review: `children` (raised, target, investors) sit beside the ring, or under it when there isn't room. */
export interface FundingRingProps { value: number; max: number; size?: number; stroke?: number; label?: string; children?: Node }
export declare function FundingRing(props: FundingRingProps): React.ReactElement;
/** PB-37: Recharts PieChart, 14 px ring with 2 px gaps, the total in the centre (`centerCaption` under it). Label each slice beside it (LegendLinks), never by colour alone. */
export interface DonutChartProps { data: { label: string; value: number; color?: string }[]; size?: number; thickness?: number; centerLabel?: string; centerCaption?: string }
export declare function DonutChart(props: DonutChartProps): React.ReactElement;
export interface ReturnsChartProps { data: { month: string; expected: number; received?: number }[]; height?: number }
export declare function ReturnsChart(props: ReturnsChartProps): React.ReactElement;
export interface PayoutsChartProps { data: { month: string; amount: number; status: 'received' | 'expected' }[]; height?: number }
export declare function PayoutsChart(props: PayoutsChartProps): React.ReactElement;
/** PB-34: Recharts stacked bars, capital below and return above. `returnLabel` null (Mudarabah) draws capital only, labelled as planned capital returns. */
export interface RepaymentScheduleChartProps { data: { label: string; capital: number; ret: number }[]; height?: number; capitalLabel?: string; returnLabel?: string | null }
export declare function RepaymentScheduleChart(props: RepaymentScheduleChartProps): React.ReactElement;
/** PB-37: Recharts BarChart layout="vertical"; each bar labelled with its name and value. */
export interface HorizontalBarChartProps { data: { label: string; value: number; color?: string }[]; format?: (v: number) => string }
export declare function HorizontalBarChart(props: HorizontalBarChartProps): React.ReactElement;
export interface LineChartProps { data: { label: string; value: number }[]; height?: number; fmtY?: (v: number) => string; threshold?: number; label?: string }
export declare function LineChart(props: LineChartProps): React.ReactElement;
export interface SparklineProps { data: number[]; width?: number; height?: number; label?: string }
export declare function Sparkline(props: SparklineProps): React.ReactElement;

/* PB-62: Update KYC */
/** The periodic KYC review banner on portal pages: warning when due soon, danger when overdue, with "Go to Update KYC". Hidden on the Update KYC pages. `kyc` is the shared auth.user.kyc prop. */
export interface KycReviewNoticeProps { kyc: { state: 'current' | 'due_soon' | 'overdue' | 'under_review'; dueDate: string; daysLeft: number; periodDays: number; url: string } | null; url?: string }
export declare function KycReviewNotice(props: KycReviewNoticeProps): React.ReactElement | null;
/** PB-37/38: the dashboards' short KYC review card: a badge, the date and "Go to Update KYC". It never repeats KycReviewNotice's warning. */
export interface KycReviewCardProps { kyc: KycReviewNoticeProps['kyc']; className?: string }
export declare function KycReviewCard(props: KycReviewCardProps): React.ReactElement | null;
/** PB-37: a chart's legend as links (dot, name as a link, share, amount), placed under a ChartFrame, never inside its image. */
export interface LegendLinksProps { items: { key: string; label: string; color: string; percent: number; value: number | string; href: string }[]; label?: string }
export declare function LegendLinks(props: LegendLinksProps): React.ReactElement;
/** PB-38: the borrower dashboard's summary of a request's assessment: RiskGradeCard and the business health result in one line. */
export interface AssessmentSummaryProps { risk: { state: 'ready' | 'pending' | 'failed'; label: string; grade?: Grade | null; meaning?: string | null }; health?: { label: string; summary: string; passed: number; total: number } | null }
export declare function AssessmentSummary(props: AssessmentSummaryProps): React.ReactElement;
/** The profile's field groups, shared by the onboarding wizard and Update KYC so each field is asked the same way. Each takes the page's Inertia `form`. */
export interface ProfileFieldsProps { form: unknown; disabled?: boolean }
export declare function PersonalFields(props: ProfileFieldsProps): React.ReactElement;
export declare function BusinessDetailsFields(props: ProfileFieldsProps & { sectors: { value: string; label: string }[] }): React.ReactElement;
export declare function AddressFields(props: ProfileFieldsProps & { atolls: { value: string; label: string; islands: { value: string; label: string }[] }[] }): React.ReactElement;
export declare function FinanceFields(props: ProfileFieldsProps & { isSme?: boolean; housing: { value: string; label: string }[]; employmentYears: { value: string; label: string }[] }): React.ReactElement;
export declare function CreditHistoryFields(props: ProfileFieldsProps): React.ReactElement;
/** An SME's business figures; the form holds `profit_kind` (lib/businessFigures.js) so a loss is entered as a positive amount. */
export declare function BusinessFiguresFields(props: ProfileFieldsProps): React.ReactElement;
/** PB-62: DocumentSlot's `slot.pendingDocument` is a new upload waiting with a KYC update, shown under the verified one. */

