import { resolveMediaUrl } from "@/lib/utils";
import { API_BASE_URL } from "@/services/client";
import { cn } from "@/lib/utils";

export function ProductImage({
  imageUrl,
  alt,
  emoji = "🍲",
  className,
}: {
  imageUrl?: string | null;
  alt: string;
  emoji?: string | null;
  className?: string;
}) {
  const src = resolveMediaUrl(imageUrl, API_BASE_URL);
  if (src) {
    return (
      // eslint-disable-next-line @next/next/no-img-element
      <img
        src={src}
        alt={alt}
        className={cn("h-9 w-9 shrink-0 rounded-sm border border-border object-cover", className)}
      />
    );
  }
  return (
    <div
      className={cn(
        "grid h-9 w-9 shrink-0 place-items-center rounded-sm bg-primary-soft text-base",
        className
      )}
    >
      {emoji ?? "🍲"}
    </div>
  );
}
