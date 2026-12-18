import * as React from "react";
import { Slot } from "@radix-ui/react-slot";
import { cva, type VariantProps } from "class-variance-authority";
import { clsx } from "clsx";
import { twMerge } from "tailwind-merge";
const styles = cva(
    "inline-flex min-h-11 items-center justify-center gap-2 rounded-md px-4 py-2 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:pointer-events-none disabled:opacity-50",
    {
        variants: {
            variant: {
                default:
                    "bg-primary text-primary-foreground hover:bg-primary-hover",
                outline:
                    "border border-border bg-card text-foreground hover:bg-muted",
            },
        },
        defaultVariants: { variant: "default" },
    },
);
type Props = React.ButtonHTMLAttributes<HTMLButtonElement> &
    VariantProps<typeof styles> & { asChild?: boolean };
export function Button({
    className,
    variant,
    asChild = false,
    ...props
}: Props) {
    const Comp = asChild ? Slot : "button";
    return (
        <Comp
            className={twMerge(clsx(styles({ variant }), className))}
            {...props}
        />
    );
}
