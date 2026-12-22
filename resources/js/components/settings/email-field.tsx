import { useState } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Props = {
    currentEmail: string;
    /** Ask for the password once the address is edited. */
    requiresPassword: boolean;
    errors: { email?: string; current_password?: string };
};

/** Email input for the profile form, with a password check when required. */
export function EmailField({ currentEmail, requiresPassword, errors }: Props) {
    const [email, setEmail] = useState(currentEmail);
    const askPassword = requiresPassword && email !== currentEmail;

    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor="email">Email address</Label>

                <Input
                    id="email"
                    type="email"
                    className="mt-1 block w-full"
                    value={email}
                    onChange={(event) => setEmail(event.target.value)}
                    name="email"
                    required
                    autoComplete="username"
                    placeholder="Email address"
                />

                <InputError className="mt-2" message={errors.email} />
            </div>

            {askPassword && (
                <div className="grid gap-2">
                    <Label htmlFor="current_password">Current password</Label>

                    <PasswordInput
                        id="current_password"
                        className="mt-1 block w-full"
                        name="current_password"
                        required
                        autoComplete="current-password"
                        placeholder="Current password"
                    />

                    <p className="text-sm text-muted-foreground">
                        Needed to change your email, because payout codes are
                        sent there.
                    </p>

                    <InputError message={errors.current_password} />
                </div>
            )}
        </>
    );
}
