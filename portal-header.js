(function () {
  if (!document.querySelector('link[rel~="icon"]')) {
    var favicon = document.createElement("link");
    favicon.rel = "icon";
    favicon.type = "image/svg+xml";
    favicon.href = "favicon.svg";
    document.head.appendChild(favicon);
  }
  var style = document.createElement("style");
  style.textContent = [
    "body{min-height:100vh}",
    ".site-header,.site-header *{box-sizing:border-box}",
    ".site-header{position:fixed;top:0;left:0;right:0;z-index:20;display:flex;align-items:center;justify-content:space-between;gap:24px;min-height:77px;padding:14px 28px;border-bottom:1px solid #d6dde3;background:#fff;font-family:Arial,Helvetica,sans-serif}",
    ".site-brand{display:flex;align-items:center;gap:10px;color:#15243a;text-decoration:none;font-weight:bold}",
    ".site-logo{display:flex;width:48px;height:48px;align-items:center;justify-content:center;background:#c92b2b;color:#fff;font-size:19px;font-weight:bold;letter-spacing:-1px}",
    ".site-nav{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:15px 22px}",
    ".site-nav a{color:#15243a;text-decoration:none;font-size:15px}",
    ".site-nav a:hover{text-decoration:underline;text-decoration-color:#163674;text-underline-offset:5px}",
    ".site-footer,.site-footer *{box-sizing:border-box}",
    ".site-footer{margin-top:auto;padding:24px 20px;border-top:1px solid #d6dde3;background:#fff;color:#5d6b80;font-family:Arial,Helvetica,sans-serif}",
    ".site-footer-inner{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px 24px;max-width:1180px;margin:0 auto}",
    ".site-footer p{margin:0;font-size:13px;line-height:1.5}",
    ".site-footer-nav{display:flex;flex-wrap:wrap;gap:10px 18px}",
    ".site-footer a{color:#163674;font-size:13px;text-underline-offset:3px}",
    ".portal-password-field{position:relative;display:block;margin-top:5px}",
    ".portal-password-field>input{margin-top:0!important;padding-right:48px!important}",
    ".portal-password-toggle{position:absolute;top:1px;right:1px;bottom:1px;display:flex;width:44px!important;min-height:0!important;align-items:center;justify-content:center;margin:0!important;padding:0!important;border:0!important;border-left:1px solid #d6dde3!important;border-radius:0 5px 5px 0!important;background:transparent!important;color:#5d6b80!important;box-shadow:none!important;cursor:pointer}",
    ".portal-password-toggle:hover{background:#f1f4f6!important;color:#163674!important}",
    ".portal-password-toggle:focus-visible{outline:2px solid #163674;outline-offset:2px}",
    ".portal-password-toggle svg{width:21px;height:21px;fill:none;stroke:currentColor;stroke-linecap:round;stroke-linejoin:round;stroke-width:1.8}",
    ".onboarding-notice{position:relative;left:-8px;box-sizing:border-box;width:100vw;border-bottom:1px solid #b9cbe0;background:#edf4fb;color:#183a63;font-family:Arial,Helvetica,sans-serif}",
    ".onboarding-notice-inner{display:grid;grid-template-columns:24px minmax(0,1fr);gap:12px;max-width:1180px;margin:0 auto;padding:14px 24px}",
    ".onboarding-notice-icon{display:flex;width:22px;height:22px;align-items:center;justify-content:center;margin-top:1px;border:2px solid currentColor;border-radius:50%;font-size:14px;font-style:normal;font-weight:bold;line-height:1}",
    ".onboarding-notice strong{display:block;margin-bottom:3px;font-size:15px}",
    ".onboarding-notice p{margin:0;color:inherit;font-size:14px;line-height:1.45}",
    "@media(max-width:700px){.onboarding-notice-inner{padding:13px 16px}}",
    "@media(max-width:700px){html{overflow-x:hidden}body{overflow-x:hidden}.site-header{align-items:stretch;flex-direction:column;gap:10px;min-height:112px;padding:12px 16px}.site-brand{min-width:0}.site-logo{width:40px;height:40px;flex:0 0 40px}.site-nav{width:100%;justify-content:flex-start;gap:8px;overflow-x:auto;padding-bottom:2px;white-space:nowrap;-webkit-overflow-scrolling:touch}.site-nav a{flex:0 0 auto;padding:4px 0;font-size:14px}main,.partner-portal,.partner-directory,.profile-page{box-sizing:border-box!important;width:100%;max-width:none!important;min-width:0;padding-left:16px!important;padding-right:16px!important;overflow-x:hidden}h1,.portal-title{font-size:28px!important;line-height:1.15!important}h2,.portal-heading{font-size:21px!important}.layout,.grid,.portal-grid,.profile-grid,.partner-filters,.guest-form,.toolbar,.filters,.picker,.group-picker{grid-template-columns:1fr!important}.layout>*,.grid>*,.portal-grid>*,form,section{min-width:0}.filters{position:static!important;justify-content:flex-start!important}.profile-card,.group-card,.card,.meeting,.item,.panel,.file-module,.guest-module,.partner-module{box-sizing:border-box;max-width:100%;min-width:0;border-radius:8px}.profile-card,.group-card,.card{grid-template-columns:48px minmax(0,1fr)!important;padding:14px!important}.avatar,.group-avatar{width:48px!important;height:48px!important;font-size:20px!important}input,select,textarea,button,.button{max-width:100%;min-height:42px;font-size:16px!important}.button-row,.actions,.file-actions,.pager-buttons{gap:8px}.button-row button,.button-row .button,.actions button,.actions .button,.picker button,.group-picker button{flex:1 1 auto;min-width:0;width:100%}.table-wrap{width:100%;max-width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch}table{min-width:680px}.pager{align-items:stretch!important;flex-direction:column!important}.cover{padding:20px!important}.details{padding-left:18px!important;padding-right:18px!important}.picture-row{align-items:flex-start!important;flex-direction:column!important}.cropper-panel{max-height:calc(100vh - 32px);overflow:auto}}"
  ].join("");
  document.head.appendChild(style);
  function updateHeaderOffset() {
    document.body.style.paddingTop = window.matchMedia("(max-width:700px)").matches ? "112px" : "77px";
  }
  updateHeaderOffset();
  window.addEventListener("resize", updateHeaderOffset);
  var header = document.createElement("header");
  header.className = "site-header";
  header.innerHTML = '<a class="site-brand" href="index.html"><span class="site-logo">EP</span><span>Partnerportalen</span></a><nav class="site-nav"><a href="index.html">Forside</a><a href="materialer.html" data-auth="member" style="display:none">Materiale</a><a href="login.html" data-auth="guest">Log ind</a><a href="min-profil.html" data-auth="member" style="display:none">Min profil</a><a href="admin.html" data-auth="admin" style="display:none">Administration</a><a href="#" data-auth="logout" style="display:none">Log ud</a></nav>';
  document.body.insertBefore(header, document.body.firstChild);
  var footer = document.createElement("footer");
  footer.className = "site-footer";
  footer.innerHTML = '<div class="site-footer-inner"><p>&copy; '+new Date().getFullYear()+' Ejendomspartner Danmark ApS &middot; CVR 38502476</p><nav class="site-footer-nav" aria-label="Juridisk information"><a href="privatlivspolitik.html">Privatlivspolitik</a><a href="cookiepolitik.html">Cookiepolitik</a><a href="samtykke.html">E-mails og kommunikation</a></nav></div>';
  document.body.appendChild(footer);
  var passwordToggleIndex = 0;
  function passwordToggleIcon(visible) {
    return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12z"/><circle cx="12" cy="12" r="2.5"/>' +
      (visible ? '<path d="M3 3l18 18"/>' : '') + '</svg>';
  }
  function enhancePasswordFields(root) {
    var inputs = [];
    if (root instanceof Element && root.matches('input[type="password"]')) inputs.push(root);
    if (root.querySelectorAll) inputs = inputs.concat(Array.from(root.querySelectorAll('input[type="password"]')));
    inputs.forEach(function (input) {
      if (input.dataset.passwordToggleReady === "true") return;
      input.dataset.passwordToggleReady = "true";
      if (!input.id) input.id = "portal-password-" + (++passwordToggleIndex);
      var wrapper = document.createElement("span");
      wrapper.className = "portal-password-field";
      input.parentNode.insertBefore(wrapper, input);
      wrapper.appendChild(input);
      var toggle = document.createElement("button");
      toggle.type = "button";
      toggle.className = "portal-password-toggle";
      toggle.setAttribute("aria-controls", input.id);
      toggle.setAttribute("aria-pressed", "false");
      toggle.setAttribute("aria-label", "Vis adgangskode");
      toggle.title = "Vis adgangskode";
      toggle.innerHTML = passwordToggleIcon(false);
      toggle.addEventListener("click", function () {
        var visible = input.type === "text";
        var start = input.selectionStart;
        var end = input.selectionEnd;
        input.type = visible ? "password" : "text";
        visible = !visible;
        var label = visible ? "Skjul adgangskode" : "Vis adgangskode";
        toggle.setAttribute("aria-pressed", String(visible));
        toggle.setAttribute("aria-label", label);
        toggle.title = label;
        toggle.innerHTML = passwordToggleIcon(visible);
        input.focus({preventScroll:true});
        if (start !== null && end !== null) input.setSelectionRange(start, end);
      });
      wrapper.appendChild(toggle);
    });
  }
  enhancePasswordFields(document);
  new MutationObserver(function (mutations) {
    mutations.forEach(function (mutation) {
      mutation.addedNodes.forEach(function (node) {
        if (node.nodeType === Node.ELEMENT_NODE) enhancePasswordFields(node);
      });
    });
  }).observe(document.body, {childList:true, subtree:true});
  PortalData.session().then(function (session) {
    header.querySelectorAll('[data-auth="guest"]').forEach(function (link) { link.style.display = session.loggedIn ? "none" : "inline"; });
    header.querySelectorAll('[data-auth="member"],[data-auth="logout"]').forEach(function (link) { link.style.display = session.loggedIn ? "inline" : "none"; });
    header.querySelectorAll('[data-auth="admin"]').forEach(function (link) { link.style.display = session.role === "admin" ? "inline" : "none"; });
    if (!session.loggedIn) return;
    return PortalData.bannerSettings().then(function (settings) {
      if (!settings.enabled) return;
      function showNotice() {
        var inner = document.createElement("div");
        var icon = document.createElement("i");
        var content = document.createElement("div");
        var title = document.createElement("strong");
        var message = document.createElement("p");
        inner.className = "onboarding-notice-inner";
        icon.className = "onboarding-notice-icon";
        icon.setAttribute("aria-hidden", "true");
        icon.textContent = "i";
        title.id = "onboarding-notice-title";
        title.textContent = settings.title;
        message.textContent = settings.message;
        content.appendChild(title);
        content.appendChild(message);
        inner.appendChild(icon);
        inner.appendChild(content);
        var notice = document.createElement("section");
        notice.className = "onboarding-notice";
        notice.setAttribute("role", "region");
        notice.setAttribute("aria-labelledby", "onboarding-notice-title");
        notice.appendChild(inner);
        header.insertAdjacentElement("afterend", notice);
      }
      if (settings.audience === "all") {
        showNotice();
        return;
      }
      if (session.role === "admin") return;
      return PortalData.myGroups().then(function (groups) {
        if (!groups.length) showNotice();
      });
    });
  }).catch(function () {});
  header.querySelector('[data-auth="logout"]').addEventListener("click", async function (event) {
    event.preventDefault();
    await PortalData.logout();
    location.href = "index.html";
  });
})();
