import { createInertiaApp } from '@inertiajs/react';
import { route } from 'ziggy-js';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import echo from '@/echo';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import OnboardingLayout from '@/layouts/onboarding-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'Trendko';

// Expose Laravel's route() helper globally via Ziggy
// The @routes Blade directive injects the Ziggy config into the page
if (typeof window !== 'undefined') {
    (window as any).route = route;
    (window as any).Echo = echo;
}

createInertiaApp({
    title: (title) => {
        if (!title) {
            return appName;
        }

        return title.includes(appName) ? title : `${title} | ${appName}`;
    },
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
                return null;
            case name === 'early-access':
                return AuthLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('legal/'):
                return null;
            case name.startsWith('onboarding/'):
                return OnboardingLayout;
            case name.startsWith('admin/'):
            case name === 'analytics/admin':
                return undefined;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
