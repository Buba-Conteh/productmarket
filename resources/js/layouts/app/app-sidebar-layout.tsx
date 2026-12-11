import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { WinnerSelectionBanner } from '@/components/campaigns/winner-selection-banner';
import { TourAutoStart } from '@/components/tour/tour-auto-start';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar" className="overflow-x-hidden">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <WinnerSelectionBanner />
                {children}
                <TourAutoStart />
            </AppContent>
        </AppShell>
    );
}
