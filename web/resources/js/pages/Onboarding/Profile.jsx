import { useForm } from '@inertiajs/react';
import Card from '../../components/Card';
import OnboardingFrame from '../../components/OnboardingFrame';
import { BusinessDetailsFields, PersonalFields } from '../../components/ProfileFields';
import RadioCards from '../../components/RadioCards';

const TYPE_ICONS = { individual: 'user', sme: 'storefront' };

/**
 * Onboarding step 1, "Your details" (PB-53; the fields are PB-09's borrower profile and PB-10's
 * investor profile; income moved to the finance step in PB-58). `profile` is null until it is first saved. A borrower also chooses
 * individual or SME, which decides their business fields here and their document slots later.
 */
export default function OnboardingProfile({ wizard, profile, borrowerTypes, sectors }) {
    const borrower = wizard.role === 'borrower';
    const form = useForm(
        borrower
            ? {
                  borrower_type: profile?.borrower_type ?? '',
                  phone: profile?.phone ?? '',
                  national_id_no: profile?.national_id_no ?? '',
                  business_name: profile?.business_name ?? '',
                  business_registration_no: profile?.business_registration_no ?? '',
                  sector: profile?.sector ?? '',
                  years_operating: profile?.years_operating ?? '',
              }
            : { phone: profile?.phone ?? '', national_id_no: profile?.national_id_no ?? '' },
    );

    const isSme = form.data.borrower_type === 'sme';

    function submit(event) {
        event.preventDefault();
        form.put(`/${wizard.role}/onboarding/profile`, { preserveScroll: true });
    }

    return (
        <OnboardingFrame wizard={wizard} onSubmit={submit} processing={form.processing}>
            <Card title="About you" description="An administrator checks these details against your documents.">
                <div className="space-y-5">
                    {borrower && (
                        <RadioCards
                            name="borrower_type"
                            legend="I am borrowing as"
                            options={borrowerTypes.map((type) => ({ ...type, icon: TYPE_ICONS[type.value] }))}
                            value={form.data.borrower_type}
                            onChange={(value) => form.setData('borrower_type', value)}
                            disabled={wizard.locked}
                            error={form.errors.borrower_type}
                        />
                    )}

                    <PersonalFields form={form} disabled={wizard.locked} />
                </div>
            </Card>

            {borrower && isSme && (
                <Card title="Your business">
                    <BusinessDetailsFields form={form} sectors={sectors} disabled={wizard.locked} />
                </Card>
            )}
        </OnboardingFrame>
    );
}

OnboardingProfile.layout = {
    title: 'Set up your account',
    description: 'A few steps, saved as you go. You can come back and finish later.',
};
