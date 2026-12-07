import CountInput from './CountInput';
import Input from './Input';
import MoneyInput from './MoneyInput';
import RadioCards from './RadioCards';
import RadioGroup from './RadioGroup';
import Select from './Select';

/**
 * The profile's field groups, shared by the onboarding wizard and Update KYC (PB-62), so a
 * field is asked the same way, with the same hints, wherever it is changed. Each takes the
 * page's Inertia `form` and `disabled`; the page wraps them in its own cards and sends them.
 *
 *   <PersonalFields form={form} />
 *   <BusinessDetailsFields form={form} sectors={sectors} />
 *   <AddressFields form={form} atolls={atolls} />
 *   <FinanceFields form={form} isSme housing={housing} employmentYears={years} />
 *   <CreditHistoryFields form={form} />
 *   <BusinessFiguresFields form={form} />   (form has profit_kind: lib/businessFigures)
 */
const text = (form, name, disabled) => ({
    id: name,
    value: form.data[name] ?? '',
    onChange: (e) => form.setData(name, e.target.value),
    error: form.errors[name],
    disabled,
});

const money = (form, name, disabled) => ({
    id: name,
    value: form.data[name],
    onValueChange: (amount) => form.setData(name, amount),
    error: form.errors[name],
    disabled,
});

const count = (form, name, disabled) => ({
    id: name,
    value: form.data[name],
    onChange: (value) => form.setData(name, value),
    error: form.errors[name],
    disabled,
});

/** PB-69: in onboarding, where date of birth is shown but not changed. */
export const DOB_SET_AT_REGISTRATION = 'From your registration. Once your account is verified, you can correct it in Update KYC.';

/**
 * PB-69: date of birth is editable when the form has a date_of_birth field (Update KYC, with
 * `latestBirthDate` as the picker's limit); otherwise `dateOfBirth` (YYYY-MM-DD, set at
 * registration) is shown read-only and isn't sent.
 */
export function PersonalFields({ form, disabled = false, dateOfBirth = null, latestBirthDate }) {
    const editable = 'date_of_birth' in form.data;

    return (
        <fieldset className="grid gap-5 @bp-sm/shell:grid-cols-2">
            <legend className="sr-only">Personal details</legend>
            <Input {...text(form, 'phone', disabled)} type="tel" label="Phone number" autoComplete="tel" hint="For example 7771234 or +960 7771234." />
            <Input {...text(form, 'national_id_no', disabled)} label="National ID card number" hint="The letter A and 6 digits, like A123456." />
            {editable ? (
                <Input
                    {...text(form, 'date_of_birth', disabled)}
                    type="date"
                    label="Date of birth"
                    autoComplete="bday"
                    max={latestBirthDate}
                    min="1900-01-02"
                    hint="As on your national ID card. You must be 18 or over."
                />
            ) : (
                dateOfBirth && <Input id="date_of_birth" type="date" label="Date of birth" value={dateOfBirth} readOnly disabled hint={DOB_SET_AT_REGISTRATION} />
            )}
        </fieldset>
    );
}

export function BusinessDetailsFields({ form, sectors, disabled = false }) {
    return (
        <fieldset className="grid gap-5 @bp-sm/shell:grid-cols-2">
            <legend className="sr-only">Business details</legend>
            <Input {...text(form, 'business_name', disabled)} label="Business name" autoComplete="organization" />
            <Input {...text(form, 'business_registration_no', disabled)} label="Business registration number" hint="As on your registration certificate, like C-0412/2021." />
            <Select
                {...text(form, 'sector', disabled)}
                onChange={(value) => form.setData('sector', value)}
                label="Sector"
                placeholder="Choose a sector"
                options={sectors}
            />
            <CountInput {...count(form, 'years_operating', disabled)} label="Years operating" />
        </fieldset>
    );
}

/**
 * The island list follows the chosen atoll; choosing another atoll clears the island.
 */
export function AddressFields({ form, atolls, disabled = false }) {
    const islands = atolls.find((atoll) => atoll.value === form.data.atoll_id)?.islands ?? [];

    return (
        <fieldset className="grid gap-5 @bp-sm/shell:grid-cols-2">
            <legend className="sr-only">Address</legend>
            <Input {...text(form, 'address_house', disabled)} label="House or building name" autoComplete="address-line1" />
            <Input {...text(form, 'address_road', disabled)} label="Road (magu)" autoComplete="address-line2" />
            <Select
                {...text(form, 'atoll_id', disabled)}
                onChange={(value) => form.setData((data) => ({ ...data, atoll_id: value, island_id: value === data.atoll_id ? data.island_id : '' }))}
                label="Atoll"
                placeholder="Choose your atoll"
                options={atolls}
            />
            <Select
                {...text(form, 'island_id', disabled)}
                onChange={(value) => form.setData('island_id', value)}
                label="Island"
                placeholder={form.data.atoll_id ? 'Choose your island' : 'Choose an atoll first'}
                options={islands}
                disabled={disabled || !form.data.atoll_id}
            />
            <Input
                {...text(form, 'postcode', disabled)}
                label="Postcode"
                inputMode="numeric"
                autoComplete="postal-code"
                maxLength={6}
                hint="5 digits"
                controlClassName="max-w-40"
            />
        </fieldset>
    );
}

export function FinanceFields({ form, isSme = false, housing, employmentYears, disabled = false }) {
    return (
        <div className="grid gap-5 @bp-sm/shell:grid-cols-2">
            <MoneyInput
                {...money(form, 'monthly_income', disabled)}
                label="Monthly income before tax"
                hint={isSme ? 'Your business’s average monthly revenue.' : 'As shown on your salary slip.'}
            />
            {/* PB-62: what is repaid on this platform is worked out from the schedules and added
                for the risk model, so only what is repaid elsewhere is asked. */}
            <MoneyInput
                {...money(form, 'monthly_debt_repayments', disabled)}
                label="Monthly repayments outside this platform"
                hint="Loans and cards elsewhere. Don’t include rent, a home loan, or what you pay on Amanah P2P. Enter 0 if you have none."
            />
            <Select
                id="employment_years"
                label={isSme ? 'Time running the business' : 'Time in your current job'}
                placeholder="Choose how long"
                options={employmentYears}
                value={form.data.employment_years}
                onChange={(value) => form.setData('employment_years', value)}
                error={form.errors.employment_years}
                disabled={disabled}
            />
            <RadioCards
                name="housing"
                legend="Housing"
                options={housing}
                value={form.data.housing}
                onChange={(value) => form.setData('housing', value)}
                error={form.errors.housing}
                disabled={disabled}
                className="@bp-sm/shell:col-span-2"
            />
        </div>
    );
}

export function CreditHistoryFields({ form, disabled = false }) {
    return (
        <div className="space-y-5">
            <CountInput {...count(form, 'open_credit_lines', disabled)} label="How many loans, financing facilities and credit cards do you have open?" hint="Count each one separately. Enter 0 if none." />
            <CountInput {...count(form, 'late_payments_2y', disabled)} label="In the past 2 years, how many times was a repayment 30 or more days late?" hint="Across all your loans and cards. Enter 0 if never." />
            <CountInput {...count(form, 'public_records', disabled)} label="How many court judgments, bankruptcies or debts written off have you had?" hint="Enter 0 if none." />
        </div>
    );
}

/**
 * An SME's business figures for the health check (PB-61; on the profile since PB-62), and the
 * number of employees and whether it is a franchise, for the business risk grade (PB-67).
 */
export function BusinessFiguresFields({ form, disabled = false }) {
    return (
        <div className="space-y-5">
            <RadioCards
                name="profit_kind"
                legend="Over the last year, on average, the business made"
                columns={2}
                options={[
                    { value: 'profit', label: 'A profit', icon: 'trend-up' },
                    { value: 'loss', label: 'A loss', icon: 'warning' },
                ]}
                value={form.data.profit_kind}
                onChange={(value) => form.setData('profit_kind', value)}
                disabled={disabled}
            />
            <div className="grid gap-5 @bp-sm/shell:grid-cols-2">
                <MoneyInput
                    {...money(form, 'monthly_profit', disabled)}
                    label={form.data.profit_kind === 'loss' ? 'Average monthly loss' : 'Average monthly profit'}
                    hint="After the business’s costs, before your own drawings."
                />
                <MoneyInput
                    {...money(form, 'monthly_business_commitments', disabled)}
                    label="Monthly business financing outside this platform"
                    hint="What the business pays each month on financing elsewhere. Enter 0 if it has none."
                />
                <MoneyInput {...money(form, 'revenue_latest_year', disabled)} label="Revenue, last full year" hint="From your financial statements." />
                <MoneyInput {...money(form, 'revenue_previous_year', disabled)} label="Revenue, the year before" />
            </div>
            {/* PB-67: the business-loan model's two answers that aren't figures. */}
            <CountInput
                {...count(form, 'employees', disabled)}
                label="How many people does the business employ?"
                hint="Full-time and part-time staff, each counted once. Don’t count yourself. Enter 0 if you run the business alone."
            />
            <RadioGroup
                name="is_franchise"
                legend="Is the business part of a franchise?"
                orientation="horizontal"
                options={[
                    { value: 'yes', label: 'Yes, it runs under a franchise' },
                    { value: 'no', label: 'No' },
                ]}
                value={form.data.is_franchise ?? undefined}
                onChange={(value) => form.setData('is_franchise', value)}
                error={form.errors.is_franchise}
                disabled={disabled}
            />
        </div>
    );
}
