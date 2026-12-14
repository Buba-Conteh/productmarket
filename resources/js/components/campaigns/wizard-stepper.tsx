import { Check } from 'lucide-react';
import { cn } from '@/lib/utils';

export type WizardStep = {
    label: string;
    description?: string;
};

type Props = {
    steps: readonly WizardStep[];
    currentStep: number;
    onStepClick?: (index: number) => void;
    className?: string;
};

/**
 * Connected horizontal wizard stepper with completed checkmarks, active step
 * ring, and a compact progress bar on small screens.
 */
export function WizardStepper({
    steps,
    currentStep,
    onStepClick,
    className,
}: Props) {
    const progressPct =
        steps.length > 1 ? (currentStep / (steps.length - 1)) * 100 : 100;

    return (
        <nav aria-label="Progress" className={cn('w-full', className)}>
            {/* Mobile compact bar */}
            <div className="space-y-2 sm:hidden">
                <div className="flex items-center justify-between text-xs">
                    <span className="font-semibold text-foreground">
                        Step {currentStep + 1} of {steps.length} ·{' '}
                        {steps[currentStep]?.label}
                    </span>
                    <span className="text-muted-foreground tabular-nums">
                        {Math.round(((currentStep + 1) / steps.length) * 100)}%
                    </span>
                </div>
                <div className="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                    <div
                        className="h-full rounded-full bg-primary transition-all duration-300"
                        style={{
                            width: `${((currentStep + 1) / steps.length) * 100}%`,
                        }}
                    />
                </div>
            </div>

            {/* Desktop connected stepper */}
            <div className="relative hidden sm:block">
                <div
                    aria-hidden
                    className="absolute top-4 right-8 left-8 h-0.5 bg-border"
                >
                    <div
                        className="h-full bg-primary transition-all duration-300"
                        style={{ width: `${progressPct}%` }}
                    />
                </div>

                <ol className="relative grid auto-cols-fr grid-flow-col gap-2">
                    {steps.map((item, i) => {
                        const isCompleted = i < currentStep;
                        const isCurrent = i === currentStep;
                        const clickable = Boolean(onStepClick && isCompleted);

                        return (
                            <li
                                key={item.label}
                                className="flex flex-col items-center text-center"
                            >
                                <button
                                    type="button"
                                    disabled={!clickable}
                                    onClick={() =>
                                        clickable && onStepClick?.(i)
                                    }
                                    className={cn(
                                        'flex size-8 items-center justify-center rounded-full border text-xs font-semibold transition-all',
                                        isCurrent &&
                                            'border-primary bg-primary text-primary-foreground ring-4 ring-primary/15',
                                        isCompleted &&
                                            'cursor-pointer border-primary bg-background text-primary hover:bg-primary hover:text-primary-foreground',
                                        !isCurrent &&
                                            !isCompleted &&
                                            'border-border bg-background text-muted-foreground',
                                    )}
                                >
                                    {isCompleted ? (
                                        <Check className="size-4" />
                                    ) : (
                                        i + 1
                                    )}
                                </button>
                                <span
                                    className={cn(
                                        'mt-2 text-xs font-medium',
                                        isCurrent
                                            ? 'text-foreground'
                                            : isCompleted
                                              ? 'text-foreground/80'
                                              : 'text-muted-foreground',
                                    )}
                                >
                                    {item.label}
                                </span>
                                {item.description && (
                                    <span className="mt-0.5 hidden text-[11px] text-muted-foreground md:block">
                                        {item.description}
                                    </span>
                                )}
                            </li>
                        );
                    })}
                </ol>
            </div>
        </nav>
    );
}
