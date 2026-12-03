import Link from "next/link";

export default function NotFound() {
  return (
    <div className="container-page grid place-items-center py-24 text-center">
      <p className="text-5xl font-extrabold text-brand-600">404</p>
      <h1 className="mt-2 text-2xl font-bold">This page isn&apos;t available</h1>
      <p className="mt-2 max-w-md text-ink-500">The listing may have been rented out or removed, or the link is wrong.</p>
      <Link href="/" className="btn-primary mt-6">Back to home</Link>
    </div>
  );
}
