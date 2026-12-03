"use client";

export default function Error({ reset }: { error: Error; reset: () => void }) {
  return (
    <div className="container-page grid place-items-center py-24 text-center">
      <h1 className="text-2xl font-bold">Something went wrong</h1>
      <p className="mt-2 text-ink-500">Please try again. If it keeps happening, we&apos;re probably already on it.</p>
      <button onClick={reset} className="btn-primary mt-6">Try again</button>
    </div>
  );
}
