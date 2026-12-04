import { useForm } from '@inertiajs/react';
import Card from '../../components/Card';
import OnboardingFrame from '../../components/OnboardingFrame';
import { AddressFields } from '../../components/ProfileFields';

/**
 * Onboarding step 2, the address (PB-53): house or building name, road (magu), atoll, island
 * and postcode. The island list follows the chosen atoll; `atolls` carries every atoll with its
 * inhabited islands, so filtering needs no request. Choosing another atoll clears the island,
 * since the old one isn't in the new list. The server checks the island belongs to the atoll.
 */
export default function OnboardingAddress({ wizard, address, atolls }) {
    const form = useForm(address);

    function submit(event) {
        event.preventDefault();
        form.put(`/${wizard.portal}/onboarding/address`, { preserveScroll: true });
    }

    return (
        <OnboardingFrame wizard={wizard} onSubmit={submit} processing={form.processing}>
            <Card title="Your address" description="Where you live. For a business, where it operates.">
                <AddressFields form={form} atolls={atolls} disabled={wizard.locked} />
            </Card>
        </OnboardingFrame>
    );
}

OnboardingAddress.layout = {
    title: 'Set up your account',
    description: 'A few steps, saved as you go. You can come back and finish later.',
};
