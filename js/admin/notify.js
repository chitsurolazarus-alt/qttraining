// Emails newsletter subscribers about a published news post or vacancy.
const API = new URL("../../api/notify.php", import.meta.url).href;

export async function emailSubscribers(type, id) {
  try {
    const res = await fetch(API, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ type, id }),
    });
    const body = await res.json().catch(() => ({}));
    if (!res.ok) return { ok: false, message: body?.error?.message || `Email failed (${res.status})` };
    if (body.subscribers === 0) return { ok: true, message: "Saved. There are no subscribers to email yet." };
    const failed = body.failed ? ` (${body.failed} could not be sent)` : "";
    return { ok: body.sent > 0, message: `Saved and emailed to ${body.sent} subscriber${body.sent === 1 ? "" : "s"}${failed}.` };
  } catch (e) {
    return { ok: false, message: "Saved, but the email could not be sent: " + e.message };
  }
}

// Shows a short message above the table that fades after a while.
export function showNotice(message, isError = false) {
  let el = document.querySelector("[data-admin-notice]");
  if (!el) {
    el = document.createElement("p");
    el.setAttribute("data-admin-notice", "");
    el.className = "form-status";
    el.style.margin = "0 0 14px";
    const toolbar = document.querySelector(".admin-toolbar");
    toolbar.insertAdjacentElement("afterend", el);
  }
  el.textContent = message;
  el.className = "form-status " + (isError ? "error" : "success");
  clearTimeout(el._t);
  el._t = setTimeout(() => { el.textContent = ""; el.className = "form-status"; }, 12000);
}
