import { Alert } from "@/components/ui/alert";

export function NoticeAlert({
  variant = "info",
  message,
  className,
}: {
  variant?: "default" | "info" | "success" | "warning" | "destructive";
  message?: string | null;
  className?: string;
}) {
  if (!message) return null;
  return (
    <Alert variant={variant} className={className}>
      {message}
    </Alert>
  );
}
