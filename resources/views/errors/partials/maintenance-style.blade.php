<style>
    *{box-sizing:border-box}
    html,body{margin:0;min-height:100%}
    body{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;
        font-family:system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#1f2933;
        background:radial-gradient(1200px 600px at 10% -10%,#e0ecff 0%,transparent 60%),radial-gradient(900px 500px at 110% 110%,#fde8d7 0%,transparent 55%),#f5f7fa}
    .mt-card{width:100%;max-width:520px;background:#fff;border-radius:18px;overflow:hidden;box-shadow:0 20px 50px -20px rgba(15,23,42,.35),0 2px 6px rgba(15,23,42,.06)}
    .mt-head{background:#1f2a37;padding:22px 28px;display:flex;align-items:center;justify-content:center}
    .mt-head img{max-height:56px;max-width:240px;object-fit:contain}
    .mt-body{padding:30px 32px 32px;text-align:center}
    .mt-icon{width:68px;height:68px;margin:0 auto 16px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:#eef4ff;color:#2563eb;animation:mt-tilt 2.4s ease-in-out infinite}
    h1{font-size:26px;line-height:1.25;margin:0 0 10px}
    .mt-lead{font-size:17px;line-height:1.55;margin:0 0 14px;color:#334155}
    .mt-note{margin:0 0 14px;padding:12px 14px;border-radius:10px;background:#fff7e6;color:#7a4b00;line-height:1.5}
    .mt-small{font-size:14px;color:#64748b;margin:18px 0 0;display:flex;align-items:center;justify-content:center;gap:8px}
    .mt-dot{width:8px;height:8px;border-radius:50%;background:#22c55e;flex:none;animation:mt-pulse 1.6s ease-in-out infinite}
    .mt-link{margin-top:18px;background:none;border:0;color:#2563eb;font:inherit;font-size:14px;cursor:pointer;text-decoration:underline}
    @keyframes mt-tilt{0%,100%{transform:rotate(-8deg)}50%{transform:rotate(8deg)}}
    @keyframes mt-pulse{0%,100%{opacity:.35}50%{opacity:1}}
    @media (prefers-reduced-motion:reduce){.mt-icon,.mt-dot{animation:none}}
    @media (prefers-color-scheme:dark){
        body{color:#e5e7eb;background:radial-gradient(1200px 600px at 10% -10%,#1e293b 0%,transparent 60%),#0f172a}
        .mt-card{background:#111827;box-shadow:0 20px 50px -20px rgba(0,0,0,.8)}
        .mt-head{background:#0b1220}
        .mt-lead{color:#cbd5e1}.mt-small{color:#94a3b8}
        .mt-icon{background:#1e3a8a;color:#bfdbfe}
        .mt-note{background:#3b2a07;color:#fde7b0}
        .mt-link{color:#93c5fd}
    }
</style>
