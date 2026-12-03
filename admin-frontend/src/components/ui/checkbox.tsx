import * as React from "react";
import { cn } from "@/lib/utils";

export const Checkbox = React.forwardRef<
  HTMLInputElement,
  React.InputHTMLAttributes<HTMLInputElement>
>(({ className, ...props }, ref) => (
  <input
    type="checkbox"
    ref={ref}
    className={cn("h-4 w-4 cursor-pointer rounded-xs accent-[var(--primary)]", className)}
    {...props}
  />
));
Checkbox.displayName = "Checkbox";
