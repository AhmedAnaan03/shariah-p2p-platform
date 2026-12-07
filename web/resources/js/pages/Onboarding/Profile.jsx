import { useForm } from '@inertiajs/react';
import Card from '../../components/Card';
import OnboardingFrame from '../../components/OnboardingFrame';
import { BusinessDetailsFields, PersonalFields } from '../../components/ProfileFields';

/**
 * Onboarding step 1, "Your details" (PB-53; the fields are PB-09's borrower profile and PB-10's
 * investor profile; income moved to the finance step in PB-58). `profile` is null until it is
 * first saved.
 *
 * ACCOUNTS-1: the account type chosen at registration decides the form: an SME also gives its
 * business details; an Individual only their own. The Shariah mode choice moved to "Start
 * investing", where it belongs to the investing side.
 */
export default function OnboardingProfile({ wizard, profile, dateOfBirth = null, isSme, sectors }) {
    const form = useForm({
        phone: profile?.phone ?? '',
        national_id_no: profile?.national_id_no ?? '',
        ...(isSme
            ? {
                  business_name: profile?.business_name ?? '',
                  business_registration_no: profile?.business_registration_no ?? '',
                  sector: profile?.sector ?? '',
                  years_operating: profile?.years_operating ?? '',
              }
            : {}),
    });

    function submit(event) {
        event.preventDefault();
        form.put(`/${wizard.portal}/onboarding/profile`, { preserveScroll: true });
    }

    return (
        <OnboardingFrame wizard={wizard} onSubmit={submit} processing={form.processing}>
            <Card title="About you" description="An administrator checks these details against your documents.">
                <PersonalFields form={form} disabled={wizard.locked} dateOfBirth={dateOfBirth} />
            </Card>

            {isSme && (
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
