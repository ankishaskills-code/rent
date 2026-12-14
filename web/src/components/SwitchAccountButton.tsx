"use client";
import { useState } from "react";

/** Logs out and opens the login page, coming back to the admin panel afterwards. */
export function SwitchAccountButton() {
  const [busy, setBusy] = useState(false);
  return (
    <button type="button" className="btn-primary mt-5 w-full" disabled={busy} onClick={async () => {
      setBusy(true);
      await fetch("/api/auth/logout", { method: "POST", headers: { "X-RM-CSRF": "1" } }).catch(() => {});
      window.location.href = "/login?next=%2Fadmin";
    }}>
      {busy ? "Logging out…" : "Log out and log in as admin"}
    </button>
  );
}
