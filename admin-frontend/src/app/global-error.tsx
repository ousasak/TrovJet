"use client";

export default function GlobalError({
  error,
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  return (
    <html lang="km">
      <body className="grid min-h-screen place-items-center bg-[#f5f7fb] px-4 text-[#0b1020]">
        <div className="w-full max-w-md rounded-md border border-[#e3e7ef] bg-white p-6 text-center shadow-sm">
          <h2 className="text-lg font-bold">Application Error</h2>
          <p className="mt-2 text-xs text-[#5b6475]">{error.message}</p>
          <button
            type="button"
            onClick={reset}
            className="mt-4 inline-flex h-8 cursor-pointer items-center rounded-sm border border-[#e3e7ef] bg-white px-3 text-xs font-semibold"
          >
            Retry
          </button>
        </div>
      </body>
    </html>
  );
}
