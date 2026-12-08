import { useForm } from '@inertiajs/react';
import Button from '../../components/Button';
import Card from '../../components/Card';
import Input from '../../components/Input';

/**
 * PB-69: "Add your date of birth", for an account made before it was asked at registration.
 * Asked once; after that it is corrected in Update KYC. A date under 18 restricts the account
 * (the server decides and says so); `today` (Malé) is the picker's upper limit.
 */
export default function DateOfBirth({ saveUrl, today }) {
    const form = useForm({ date_of_birth: '' });

    function submit(event) {
        event.preventDefault();
        form.post(saveUrl, { preserveScroll: true });
    }

    return (
        <Card title="Your date of birth" description="We now ask every account for its date of birth, as on the national ID card. You add it once; after that you can correct it in Update KYC.">
            <form onSubmit={submit} noValidate className="space-y-5">
                <Input
                    id="date_of_birth"
                    type="date"
                    label="Date of birth"
                    autoComplete="bday"
                    max={today}
                    min="1900-01-02"
                    value={form.data.date_of_birth}
                    onChange={(e) => form.setData('date_of_birth', e.target.value)}
                    error={form.errors.date_of_birth}
                />
                <Button type="submit" loading={form.processing}>
                    Save date of birth
                </Button>
            </form>
        </Card>
    );
}

DateOfBirth.layout = { title: 'Add your date of birth' };
