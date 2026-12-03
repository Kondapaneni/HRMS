import nodemailer from "npm:nodemailer@10.6.3";

const reply = (status: number, value: Record<string, unknown>) =>
  new Response(JSON.stringify(value), { status, headers: { "Content-Type": "application/json", "Cache-Control": "no-store" } });

async function rpc(name: string, args: Record<string, unknown> = {}) {
  const url = Deno.env.get("SUPABASE_URL");
  const key = Deno.env.get("SUPABASE_SERVICE_ROLE_KEY");
  if (!url || !key) throw new Error("database_configuration_missing");
  const res = await fetch(url + "/rest/v1/rpc/" + name, {
    method: "POST",
    headers: { apikey: key, Authorization: "Bearer " + key, "Content-Type": "application/json" },
    body: JSON.stringify(args),
    signal: AbortSignal.timeout(10000),
  });
  if (!res.ok) throw new Error("database_rpc_failed_" + res.status);
  return await res.json();
}
Deno.serve(async (req) => {
  if (req.method !== "POST") return reply(405, { error: "method_not_allowed" });
  const token = req.headers.get("x-mail-worker-token") || "";
  if (!/^[a-f0-9]{64}$/.test(token)) return reply(401, { error: "unauthorized" });
  try {
    if (await rpc("email_worker_authorized", { p_token: token }) !== true)
      return reply(401, { error: "unauthorized" });
    const user = Deno.env.get("GMAIL_USER")?.trim();
    const pass = Deno.env.get("GMAIL_APP_PASSWORD")?.replace(/\s/g, "");
    if (!user || !pass) {
      const missing = [!user ? "GMAIL_USER" : null, !pass ? "GMAIL_APP_PASSWORD" : null].filter(Boolean);
      console.warn("email_worker: SMTP credentials missing: " + missing.join(", "));
      return reply(503, { error: "smtp_credentials_missing", missing });
    }
    const transport = nodemailer.createTransport({
      host: "smtp.gmail.com", port: 465, secure: true,
      auth: { user, pass }, tls: { rejectUnauthorized: true },
      connectionTimeout: 10000, greetingTimeout: 10000, socketTimeout: 18000,
      disableFileAccess: true, disableUrlAccess: true,
    });
    try { await transport.verify(); }
    catch {
      console.warn("email_worker: SMTP preflight failed");
      return reply(503, { error: "smtp_preflight_failed" });
    }
    const rows = await rpc("email_worker_claim");
    const row = rows?.[0];
    if (!row) return reply(200, { status: "empty" });
    const finish = async (outcome: string, code: string | null) => {
      if (await rpc("email_worker_finish", {
        p_id: row.id, p_claim: row.claim_token, p_outcome: outcome, p_code: code
      }) !== true) throw new Error("queue_claim_lost");
    };
    if (typeof row.to_email !== "string" || !/^[^\s@,;<>]+@[^\s@,;<>]+\.[^\s@,;<>]+$/.test(row.to_email)
        || typeof row.subject !== "string" || /[\r\n]/.test(row.subject) || typeof row.body !== "string") {
      await finish("failed", "invalid_message");
      return reply(200, { status: "failed" });
    }
    let outcome = "processed";
    let errorCode: string | null = null;
    try {
      const result = await transport.sendMail({
        from: user, to: { address: row.to_email, name: "" },
        envelope: { from: user, to: [row.to_email] },
        subject: row.subject, html: row.body,
        messageId: "<" + row.id + "@karyahr.mail>",
        disableFileAccess: true, disableUrlAccess: true,
      });
      if (!result.accepted || result.accepted.length !== 1) {
        outcome = "needs_review"; errorCode = "smtp_acceptance_uncertain";
      }
    } catch (err) {
      const e = err as { responseCode?: number; command?: string };
      const code = Number(e.responseCode);
      const explicit = /^(MAIL FROM|RCPT TO|DATA)$/i.test(e.command || "");
      outcome = explicit && code >= 400 && code < 500 ? "retry"
        : explicit && code >= 500 && code < 600 ? "failed" : "needs_review";
      errorCode = Number.isInteger(code) && code >= 400 && code < 600 ? "smtp_" + code : "smtp_delivery_uncertain";
      console.warn("email_worker: delivery outcome " + outcome + " " + errorCode);
    }
    // Never resend automatically if SMTP accepted but recording the result fails.
    await finish(outcome, errorCode);
    return reply(200, { status: outcome });
  } catch {
    console.error("email_worker: internal processing error");
    return reply(503, { error: "queue_processing_error" });
  }
});