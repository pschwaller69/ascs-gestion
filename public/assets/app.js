(function () {
    'use strict';

    function $(sel, root) { return (root || document).querySelector(sel); }
    function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

    // Onglets du ruban
    var onglets = $$('[data-onglet]');
    onglets.forEach(function (tab) {
        tab.addEventListener('click', function () {
            onglets.forEach(function (t) {
                var actif = t === tab;
                t.setAttribute('aria-selected', actif ? 'true' : 'false');
                var p = document.getElementById('panneau-' + t.getAttribute('data-onglet'));
                if (p) { p.hidden = !actif; }
            });
        });
    });

    // Sélecteur de saison : envoi immédiat
    $$('[data-autosubmit]').forEach(function (el) {
        el.addEventListener('change', function () { el.form.submit(); });
    });

    // Confirmation avant action irréversible
    $$('form[data-confirmer]').forEach(function (f) {
        f.addEventListener('submit', function (ev) {
            if (!window.confirm(f.getAttribute('data-confirmer'))) { ev.preventDefault(); }
        });
    });

    // Fiche adhérent : copie nom/prénom vers le parent
    var copie = $('#copie-parent');
    if (copie) {
        copie.addEventListener('click', function () {
            $('#f_nom_parent').value = $('#f_nom').value;
            $('#f_prenom_parent').value = $('#f_prenom').value;
        });
    }

    // Fiche adhérent : fiches ressemblantes pendant la saisie
    var zone = $('#zone-doublons');
    var form = $('#form-adherent');
    if (zone && form) {
        var minuteur = null;
        var champs = ['nom', 'prenom', 'mail', 'telephone1', 'telephone2', 'date_naissance'];
        var interroger = function () {
            var q = new URLSearchParams();
            champs.forEach(function (c) { var el = $('#f_' + c); if (el && el.value.trim()) { q.set(c, el.value.trim()); } });
            if (zone.getAttribute('data-sauf') !== '0') { q.set('sauf', zone.getAttribute('data-sauf')); }
            if (!q.has('nom') && !q.has('prenom')) { zone.hidden = true; return; }
            fetch(zone.getAttribute('data-url') + '?' + q.toString(), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : []; })
                .then(function (liste) {
                    zone.textContent = '';
                    if (!liste.length) { zone.hidden = true; return; }
                    var titre = document.createElement('p');
                    titre.className = 'titre-doublons';
                    titre.textContent = liste.length > 1 ? 'Ces fiches existent déjà et ressemblent à votre saisie :' : 'Cette fiche existe déjà et ressemble à votre saisie :';
                    zone.appendChild(titre);
                    var ul = document.createElement('ul');
                    liste.forEach(function (f) {
                        var li = document.createElement('li');
                        var a = document.createElement('a');
                        a.href = f.url; a.textContent = f.nom || '(sans nom)';
                        li.appendChild(a);
                        var badge = document.createElement('span');
                        badge.className = 'pastille pastille-niv-' + f.niveau;
                        badge.textContent = f.libelle;
                        li.appendChild(document.createTextNode(' '));
                        li.appendChild(badge);
                        li.appendChild(document.createTextNode(' ' + (f.naissance ? 'né(e) le ' + f.naissance + ' — ' : '') + f.raisons.join(', ')));
                        ul.appendChild(li);
                    });
                    zone.appendChild(ul);
                    zone.hidden = false;
                })
                .catch(function () { /* la vérification serveur reste active à l'enregistrement */ });
        };
        champs.forEach(function (c) {
            var el = $('#f_' + c);
            if (el) { el.addEventListener('input', function () { clearTimeout(minuteur); minuteur = setTimeout(interroger, 400); }); }
        });
        if ($('#f_nom').value || $('#f_prenom').value) { interroger(); }
    }

    // Inscription : le montant se remplit avec le tarif de la section tant qu'il n'a pas été modifié à la main
    var sel = $('[data-prix-section]');
    if (sel) {
        var montant = $('#f_montant');
        var dernier = (sel.selectedOptions[0] && sel.selectedOptions[0].getAttribute('data-montant')) || '';
        sel.addEventListener('change', function () {
            var nouveau = (sel.selectedOptions[0] && sel.selectedOptions[0].getAttribute('data-montant')) || '';
            if (montant.value === '' || montant.value === dernier) { montant.value = nouveau; }
            dernier = nouveau;
        });
        if (montant.value === '' && dernier) { montant.value = dernier; }
    }

    // Règlement : dates de pose des chèques (1er ou 15 du mois)
    var mode = $('[data-mode-cheque]');
    var rapide = $('#dates-cheque');
    var date = $('#f_date_reglement');
    if (mode && rapide && date) {
        var maj = function () { rapide.hidden = mode.value !== mode.getAttribute('data-mode-cheque'); };
        var iso = function (d) {
            var m = d.getMonth() + 1, j = d.getDate();
            return d.getFullYear() + '-' + (m < 10 ? '0' : '') + m + '-' + (j < 10 ? '0' : '') + j;
        };
        mode.addEventListener('change', maj);
        maj();
        $$('[data-pose-date]', rapide).forEach(function (b) {
            b.addEventListener('click', function () { date.value = b.getAttribute('data-pose-date'); });
        });
        $$('[data-pose]', rapide).forEach(function (b) {
            b.addEventListener('click', function () {
                var auj = new Date(), jour = b.getAttribute('data-pose');
                var d = jour === '1'
                    ? new Date(auj.getFullYear(), auj.getMonth() + 1, 1)
                    : new Date(auj.getFullYear(), auj.getMonth() + (auj.getDate() < 15 ? 0 : 1), 15);
                date.value = iso(d);
            });
        });
    }
}());

// Validation HelloAsso : afficher la nouvelle fiche seulement si « Nouvelle fiche » est choisie
(function () {
    'use strict';
    var zone = document.getElementById('nouvelle-fiche');
    if (!zone) { return; }
    var radios = document.querySelectorAll('[data-choix-adherent]');
    var maj = function () {
        var choisi = document.querySelector('[data-choix-adherent]:checked');
        zone.hidden = !(choisi && choisi.value === 'nouveau');
    };
    Array.prototype.forEach.call(radios, function (r) { r.addEventListener('change', maj); });
    maj();
}());

// QR codes (bibliothèque qrcode-generator, chargée seulement sur les pages qui en affichent)
(function () {
    'use strict';
    if (typeof window.qrcode !== 'function') { return; }
    Array.prototype.forEach.call(document.querySelectorAll('[data-qr]'), function (el) {
        var qr = window.qrcode(0, 'M');
        qr.addData(el.getAttribute('data-qr'));
        qr.make();
        el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 16, scalable: true }); // marge blanche de 4 modules, nécessaire à la lecture
    });
}());

// Bouton « Imprimer »
(function () {
    'use strict';
    Array.prototype.forEach.call(document.querySelectorAll('[data-imprimer]'), function (b) {
        b.addEventListener('click', function () { window.print(); });
    });
}());

// Formulaire d'inscription : ancien adhérent retrouvé par nom, prénom et date de naissance ; ses coordonnées sont reprises
// côté serveur (jamais envoyées au navigateur) et les champs correspondants sont masqués
(function () {
    'use strict';
    var bloc = document.getElementById('bloc-reprise');
    var champ = document.getElementById('f_reprise');
    if (!bloc || !champ) { return; }
    var form = bloc.closest('form');
    var changees = form.querySelector('[name="coord_changees"]');
    var ids = ['f_nom', 'f_prenom', 'f_date_naissance'];
    var derniere = '', mineur = bloc.getAttribute('data-mineur') === '1';
    window.ascsRepriseActive = function () { return champ.value === '1' && !(changees && changees.checked); };
    var appliquer = function () {
        var actif = window.ascsRepriseActive();
        bloc.hidden = champ.value !== '1';
        var m = bloc.querySelector('[data-reprise-mineur]'); if (m) { m.hidden = !mineur; }
        Array.prototype.forEach.call(form.querySelectorAll('[data-reprise-cache]'), function (el) {
            if (!el.hasAttribute('data-bloc-parent')) { el.hidden = actif; }
        });
        document.dispatchEvent(new Event('ascs:reprise'));
    };
    var chercher = function () {
        var v = ids.map(function (id) { var el = document.getElementById(id); return el ? el.value.trim() : ''; });
        if (!v[0] || !v[1] || !/^\d{4}-\d{2}-\d{2}$/.test(v[2])) { return; }
        var cle = v.join('|').toLowerCase();
        if (cle === derniere) { return; }
        derniere = cle;
        var fd = new FormData();
        fd.append('_csrf', form.querySelector('[name="_csrf"]').value);
        fd.append('nom', v[0]); fd.append('prenom', v[1]); fd.append('date_naissance', v[2]);
        fetch(bloc.getAttribute('data-url'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                champ.value = j.trouve ? '1' : '';
                mineur = !!j.mineur;
                form.setAttribute('data-reprise-rillieux', j.trouve && j.rillieux ? '1' : '');
                appliquer();
            })
            .catch(function () { champ.value = ''; appliquer(); });
    };
    ids.forEach(function (id) { var el = document.getElementById(id); if (el) { el.addEventListener('change', chercher); el.addEventListener('blur', chercher); } });
    if (changees) { changees.addEventListener('change', appliquer); }
    appliquer();
}());

// Formulaire public : le bloc « parent » ne s'affiche que pour un mineur (il reste visible sans JavaScript)
(function () {
    'use strict';
    var bloc = document.querySelector('[data-bloc-parent]');
    var dn = document.getElementById('f_date_naissance');
    if (!bloc || !dn) { return; }
    var maj = function () {
        if (window.ascsRepriseActive && window.ascsRepriseActive()) { bloc.hidden = true; return; }
        if (!dn.value) { bloc.hidden = false; return; }
        var n = new Date(dn.value + 'T00:00:00'), a = new Date();
        var age = a.getFullYear() - n.getFullYear() - ((a.getMonth() < n.getMonth() || (a.getMonth() === n.getMonth() && a.getDate() < n.getDate())) ? 1 : 0);
        bloc.hidden = age >= 18;
    };
    dn.addEventListener('change', maj);
    dn.addEventListener('input', maj);
    document.addEventListener('ascs:reprise', maj);
    maj();
    var resume = document.getElementById('resume-erreurs');
    if (resume) { resume.focus(); }
}());

// Remise de chèques : « tout cocher » et calcul en direct du nombre de remises (30 chèques au plus)
(function () {
    'use strict';
    var form = document.getElementById('form-remise');
    if (!form) { return; }
    var max = parseInt(form.getAttribute('data-max'), 10) || 30;
    var cases = form.querySelectorAll('input[name="cheques[]"]');
    var tout = form.querySelector('[data-tout]');
    var resume = document.getElementById('resume-remise');
    var euros = function (v) { return v.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'; };
    var maj = function () {
        var n = 0, total = 0;
        Array.prototype.forEach.call(cases, function (c) { if (c.checked) { n++; total += parseFloat(c.getAttribute('data-montant')) || 0; } });
        var k = Math.ceil(n / max), tailles = [];
        for (var i = 0; i < k; i++) { tailles.push(Math.floor(n / k) + (i < n % k ? 1 : 0)); }
        resume.textContent = '';
        var b = document.createElement('strong');
        b.textContent = n + ' chèque' + (n > 1 ? 's' : '') + ', ' + euros(total);
        resume.appendChild(b);
        resume.appendChild(document.createTextNode(n === 0 ? '. Cochez au moins un chèque.'
            : k > 1 ? '. La banque limite une remise à ' + max + ' chèques : ils seront répartis sur ' + k + ' remises (' + tailles.join(' + ') + ' chèques), avec un bordereau chacune.'
            : '. Une seule remise suffit.'));
        if (tout) { tout.checked = n === cases.length; tout.indeterminate = n > 0 && n < cases.length; }
    };
    Array.prototype.forEach.call(cases, function (c) { c.addEventListener('change', maj); });
    if (tout) { tout.addEventListener('change', function () { Array.prototype.forEach.call(cases, function (c) { c.checked = tout.checked; }); maj(); }); }
}());

// Règlement : aides (coupons mairie, Pass Sport, Pass Région, Pass Senior) — montant proposé, toujours modifiable
(function () {
    'use strict';
    var mode = document.getElementById('f_mode_reglement_id');
    var montant = document.getElementById('f_montant');
    var ref = document.getElementById('f_identifiant');
    var date = document.getElementById('f_date_reglement');
    if (!mode || !montant || !ref) { return; }
    // Date d'encaissement prévue de l'aide : remplace la date tant qu'elle n'a pas été changée à la main
    var dateAuto = date ? date.value : '';
    var poserDate = function (d) {
        if (!date || !d) { return; }
        if (date.value === '' || date.value === dateAuto) { date.value = d; }
        dateAuto = d;
    };
    // On ne remplace que ce que l'application a elle-même proposé (jamais une saisie de l'utilisateur)
    var auto = { montant: null, reference: '' };
    var appliquer = function (m, r) {
        if (montant.value === '' || montant.value === auto.montant || auto.montant === null) { montant.value = m; }
        if (ref.value === '' || ref.value === auto.reference) { ref.value = r; }
        auto = { montant: m, reference: r };
    };
    Array.prototype.forEach.call(document.querySelectorAll('[data-aide]'), function (b) {
        b.addEventListener('click', function () {
            mode.value = b.getAttribute('data-mode');
            mode.dispatchEvent(new Event('change', { bubbles: true }));
            montant.value = b.getAttribute('data-montant');
            ref.value = b.getAttribute('data-reference');
            auto = { montant: montant.value, reference: ref.value };
            poserDate(b.getAttribute('data-date'));
            montant.focus();
            montant.select();
        });
    });
    // Date tapée à la main : jamais remplacée (les boutons « Prochain 1er / 15 » ne comptent pas comme une saisie)
    var dateManuelle = false;
    if (date) { date.addEventListener('input', function () { dateManuelle = true; }); }
    var initial = montant.value;
    mode.addEventListener('change', function () {
        var o = mode.selectedOptions[0];
        // CB et espèces : payées sur place, donc datées du jour (même après une date de pose de chèque ou d'aide proposée)
        if (o && date && o.hasAttribute('data-date-jour') && !dateManuelle) {
            var a = new Date(), mm = a.getMonth() + 1, jj = a.getDate();
            date.value = a.getFullYear() + '-' + (mm < 10 ? '0' : '') + mm + '-' + (jj < 10 ? '0' : '') + jj;
            dateAuto = date.value;
        }
        if (!o || !o.hasAttribute('data-montant')) { return; }
        if (auto.montant === null) { auto.montant = initial; }
        appliquer(o.getAttribute('data-montant'), o.getAttribute('data-reference') || '');
        poserDate(o.getAttribute('data-date'));
    });
}());

// Application installable : enregistrement du service worker (HTTPS uniquement ; il ne garde aucune page ni donnée)
(function () {
    'use strict';
    if (!('serviceWorker' in navigator)) { return; }
    var script = document.querySelector('script[data-sw]');
    if (!script) { return; }
    window.addEventListener('load', function () {
        navigator.serviceWorker.register(script.getAttribute('data-sw'), { scope: script.getAttribute('data-sw').replace(/sw\.js.*$/, '') })
            .catch(function () { /* l'application fonctionne aussi sans */ });
    });
}());

// Pages des animateurs et contrôleurs : bouton « Installer sur votre téléphone »
// Android / Chrome / Edge : vraie fenêtre d'installation (beforeinstallprompt) ; iPhone : explications (Partager > Sur l'écran d'accueil).
(function () {
    'use strict';
    var bloc = document.getElementById('installer');
    if (!bloc) { return; }
    var installee = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
    if (installee) { return; }
    var CLE = 'ascs-installer-plus-tard';
    try {
        var t = parseInt(window.localStorage.getItem(CLE) || '0', 10);
        if (t && Date.now() - t < 14 * 86400000) { return; }
    } catch (e) { /* stockage indisponible : on affiche quand même */ }
    var ua = navigator.userAgent || '';
    var ios = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var mobile = ios || /Android|Mobi/i.test(ua);
    var bouton = document.getElementById('installer-bouton');
    var aideIos = document.getElementById('installer-ios');
    var aideAndroid = document.getElementById('installer-android');
    var invite = null;
    var montrer = function () { bloc.hidden = false; };

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        invite = e;
        aideAndroid.hidden = true;
        montrer();
    });
    window.addEventListener('appinstalled', function () { bloc.hidden = true; });
    if (ios) {
        montrer();
    } else if (mobile) {
        // Navigateur sans fenêtre d'installation (Firefox, certains Samsung…) : explications par le menu
        window.setTimeout(function () { if (!invite) { montrer(); } }, 2500);
    }

    bouton.addEventListener('click', function () {
        if (invite) {
            invite.prompt();
            invite.userChoice.then(function (r) { if (r && r.outcome === 'accepted') { bloc.hidden = true; } invite = null; });
            return;
        }
        // L'iPhone installe l'adresse affichée : on revient à l'adresse de départ (sans date ni cours choisis)
        var depart = bloc.getAttribute('data-depart');
        if (depart && window.history && window.history.replaceState && window.location.pathname + window.location.search !== depart) {
            try { window.history.replaceState(null, '', depart); } catch (e) { /* sans effet */ }
        }
        (ios ? aideIos : aideAndroid).hidden = false;
        bouton.hidden = true;
    });
    document.getElementById('installer-plus-tard').addEventListener('click', function () {
        bloc.hidden = true;
        try { window.localStorage.setItem(CLE, String(Date.now())); } catch (e) { /* sans effet */ }
    });
}());

// Liste de présence : compteur des présents en direct
(function () {
    'use strict';
    var form = document.getElementById('form-presence');
    var compte = document.getElementById('compte-presents');
    if (!form || !compte) { return; }
    var cases = form.querySelectorAll('input[name="present[]"], input[name="present_libre[]"]');
    var maj = function () {
        var n = 0;
        Array.prototype.forEach.call(cases, function (c) { if (c.checked) { n++; } });
        compte.textContent = n + ' présent(s) sur ' + cases.length;
    };
    Array.prototype.forEach.call(cases, function (c) { c.addEventListener('change', maj); });
}());

// Mailing : choix des sections affiché seulement pour la cible « sections choisies »
(function () {
    'use strict';
    var bloc = document.getElementById('choix-sections');
    if (!bloc) { return; }
    var unique = document.getElementById('choix-section-unique');
    Array.prototype.forEach.call(document.querySelectorAll('input[name="cible"]'), function (r) {
        r.addEventListener('change', function () {
            if (!r.checked) { return; }
            bloc.hidden = r.value !== 'section';
            if (unique) { unique.hidden = r.value !== 'section_importante'; }
        });
    });
}());

// SMS : nombre de caractères et de SMS (160 par SMS, 153 au-delà ; 70/67 avec des caractères hors alphabet SMS)
(function () {
    'use strict';
    var sortie = document.getElementById('compteur-sms');
    var texte = document.getElementById('f_texte');
    if (!sortie || !texte) { return; }
    var gsm = /^[\n\r\x20-\x7E£¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉÄÖÑÜ§¿äöñüà€]*$/;
    var maj = function () {
        var t = texte.value, n = Array.from(t).length, ok = gsm.test(t);
        var un = ok ? 160 : 70, plus = ok ? 153 : 67;
        var parts = n <= un ? 1 : Math.ceil(n / plus);
        sortie.textContent = n + ' caractère' + (n > 1 ? 's' : '') + ' (avant remplacement de {prenom}) : ' + parts + ' SMS par destinataire'
            + (ok ? '.' : ' (un caractère spécial limite le SMS à 70 caractères).');
    };
    texte.addEventListener('input', maj);
    maj();
}());

// SMS depuis le téléphone : sur iPhone, plusieurs destinataires s'écrivent sms:/open?addresses=…&body=…
(function () {
    'use strict';
    if (!/iPhone|iPad|iPod/.test(navigator.userAgent)) { return; }
    Array.prototype.forEach.call(document.querySelectorAll('[data-sms-numeros]'), function (a) {
        var corps = a.getAttribute('data-sms-texte').replace(/\{prenom\}|\{nom\}/g, '').replace(/ +,/g, ',');
        a.href = 'sms:/open?addresses=' + a.getAttribute('data-sms-numeros') + '&body=' + encodeURIComponent(corps);
    });
}());

// Bulletin d'inscription en ligne : blocs conditionnels, signature proposée, récapitulatif du montant
(function () {
    'use strict';
    var recap = document.getElementById('recap');
    if (!recap) { return; }
    var form = recap.closest('form');
    var montrer = function (id, oui) { var el = document.getElementById(id); if (el) { el.hidden = !oui; } };
    var coche = function (sel) { var el = form.querySelector(sel); return !!(el && el.checked); };
    var norm = function (t) { return (t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); };
    var euros = function (v) { return v.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'; };
    var val = function (id) { var el = document.getElementById(id); return el ? el.value.trim() : ''; };
    var signature = document.getElementById('f_soussigne');
    var signatureAuto = signature ? signature.value : '';
    var ligne = function (lib, montant, classe) {
        var li = document.createElement('li'); if (classe) { li.className = classe; }
        var a = document.createElement('span'); a.textContent = lib;
        var b = document.createElement('span'); b.textContent = montant;
        li.appendChild(a); li.appendChild(b); return li;
    };
    var maj = function () {
        montrer('bloc-nb-cheques', coche('[data-moyen="cheque"]'));
        montrer('note-ancv', coche('[data-moyen="ancv"]'));
        // Aides réservées aux activités sportives ou culturelles (famille de la section)
        var natures = {};
        Array.prototype.forEach.call(form.querySelectorAll('input[name="sections[]"]:checked'), function (c) { natures[c.getAttribute('data-nature')] = true; });
        var dn = val('f_date_naissance'), age = null;
        if (/^\d{4}-\d{2}-\d{2}$/.test(dn)) {
            var nai = new Date(dn + 'T00:00:00'), auj = new Date();
            age = auj.getFullYear() - nai.getFullYear() - ((auj.getMonth() < nai.getMonth() || (auj.getMonth() === nai.getMonth() && auj.getDate() < nai.getDate())) ? 1 : 0);
        }
        Array.prototype.forEach.call(form.querySelectorAll('[data-nature-aide], [data-age-min]'), function (b) {
            var nat = b.getAttribute('data-nature-aide'), min = parseInt(b.getAttribute('data-age-min') || '0', 10);
            var ok = (!nat || !!natures[nat]) && (!min || (age !== null && age >= min));
            var cb = b.querySelector('input[name="aides[]"]');
            if (cb) { cb.disabled = !ok; if (!ok) { cb.checked = false; } }
            b.classList.toggle('aide-indisponible', !ok);
        });
        montrer('bloc-code-pass', coche('#aide-pass_sport'));
        montrer('bloc-carte-region', coche('#aide-pass_region') || coche('#aide-pass_senior'));
        montrer('bloc-option', coche('#ass-oui'));
        // Signature proposée : le parent pour un mineur, sinon l'adhérent (tant qu'elle n'a pas été modifiée à la main)
        if (signature && (signature.value === '' || signature.value === signatureAuto) && !(window.ascsRepriseActive && window.ascsRepriseActive() && age !== null && age < 18)) {
            var parent = (val('f_prenom_parent') + ' ' + val('f_nom_parent')).trim();
            var bloc = document.querySelector('[data-bloc-parent]');
            signatureAuto = (bloc && !bloc.hidden && parent) ? parent : (val('f_prenom') + ' ' + val('f_nom')).trim();
            signature.value = signatureAuto;
        }
        var cp = val('f_code_postal').replace(/\D/g, ''), ville = norm(val('f_ville'));
        var rill = cp === '69140' || ville.indexOf('rillieux') >= 0 || ville.indexOf('crepieux') >= 0;
        if (window.ascsRepriseActive && window.ascsRepriseActive() && !cp && !ville) { rill = form.getAttribute('data-reprise-rillieux') === '1'; }
        var total = 0, n = 0;
        var ul = document.createElement('ul');
        Array.prototype.forEach.call(form.querySelectorAll('input[name="sections[]"]:checked'), function (c) {
            var t = parseFloat(c.getAttribute(rill ? 'data-tarif-rillieux' : 'data-tarif')) || 0;
            total += t; n++;
            ul.appendChild(ligne(c.getAttribute('data-titre'), euros(t)));
        });
        recap.textContent = '';
        if (!n) { var p = document.createElement('p'); p.className = 'aide'; p.textContent = 'Cochez vos activités pour voir le montant.'; recap.appendChild(p); return; }
        var aides = 0;
        Array.prototype.forEach.call(form.querySelectorAll('input[name="aides[]"]:checked'), function (c) {
            var m = parseFloat(c.getAttribute('data-aide-montant')) || 0; aides += m;
            ul.appendChild(ligne(c.getAttribute('data-aide-libelle'), '− ' + euros(m), 'recap-aide'));
        });
        var frais = coche('[data-moyen="ancv"]') ? 5 : 0;
        if (frais) { ul.appendChild(ligne('Frais de gestion ANCV', euros(frais))); }
        var h = document.createElement('h3'); h.textContent = 'Récapitulatif';
        recap.appendChild(h); recap.appendChild(ul);
        var reste = Math.max(0, total - aides) + frais;
        var tot = document.createElement('p'); tot.className = 'recap-total';
        tot.appendChild(document.createTextNode('Reste à régler : ')); var s = document.createElement('strong'); s.textContent = euros(reste); tot.appendChild(s);
        recap.appendChild(tot);
        var note = document.createElement('p'); note.className = 'aide';
        note.textContent = (rill ? 'Tarif habitant de Rillieux (10 € de réduction sur la plupart des activités). ' : 'Tarif extérieur : les habitants de Rillieux ont 10 € de réduction sur la plupart des activités. ')
            + 'Montant indicatif, confirmé par le bureau.';
        recap.appendChild(note);
    };
    form.addEventListener('change', maj);
    document.addEventListener('ascs:reprise', maj);
    form.addEventListener('input', function (ev) { if (/^f_(nom|prenom|nom_parent|prenom_parent|code_postal|ville|date_naissance)$/.test(ev.target.id)) { maj(); } });
    maj();
}());

// Nouveau mail / SMS : nombre de destinataires recalculé dès qu'on change la cible ou les sections
(function () {
    'use strict';
    var bloc = document.getElementById('compteur-dest');
    if (!bloc) { return; }
    var form = bloc.closest('form');
    var noms = document.getElementById('noms-dest');
    var exclus = document.getElementById('exclus-dest');
    var libelles = JSON.parse(exclus.getAttribute('data-libelles') || '{}');
    var minuteur = null;
    var maj = function () {
        var q = new URLSearchParams();
        q.set('canal', form.querySelector('[name="canal"]').value);
        var c = form.querySelector('[name="cible"]:checked'); if (c) { q.set('cible', c.value); }
        Array.prototype.forEach.call(form.querySelectorAll('[name="sections[]"]:checked'), function (s) { q.append('sections[]', s.value); });
        var u = form.querySelector('[name="section_unique"]:checked'); if (u) { q.set('section_unique', u.value); }
        bloc.classList.add('en-cours');
        fetch(bloc.getAttribute('data-url') + '?' + q.toString(), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                bloc.querySelector('.val').textContent = d.n;
                bloc.querySelector('.lib').textContent = 'destinataire' + (d.n > 1 ? 's' : '') + ' pour ce choix (' + (q.get('cible') === 'section_importante' || q.get('cible') === 'ca' ? 'saison en cours' : 'saison choisie en haut de page') + ')';
                noms.textContent = d.noms.join(', ');
                var parts = Object.keys(d.exclus).map(function (k) { return d.exclus[k] + ' ' + (libelles[k] || k); });
                exclus.textContent = parts.length ? 'Exclus : ' + parts.join(', ') + '.' : '';
            })
            .catch(function () {})
            .then(function () { bloc.classList.remove('en-cours'); });
    };
    form.addEventListener('change', function (ev) {
        if (ev.target.name === 'cible' || ev.target.name === 'sections[]' || ev.target.name === 'section_unique') { clearTimeout(minuteur); minuteur = setTimeout(maj, 150); }
    });
}());

// Liste de présence : recherche par nom
(function () {
    'use strict';
    var champ = document.querySelector('[data-filtre-liste]');
    if (!champ) { return; }
    var liste = document.getElementById(champ.getAttribute('data-filtre-liste'));
    var norm = function (t) { return (t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
    champ.addEventListener('input', function () {
        var v = norm(champ.value.trim());
        // Liste simple (li) ou regroupée par jour (section > ul > li)
        Array.prototype.forEach.call(liste.querySelectorAll('li[data-nom]'), function (li) { li.hidden = v !== '' && norm(li.getAttribute('data-nom')).indexOf(v) === -1; });
        Array.prototype.forEach.call(liste.querySelectorAll('section[data-nom]'), function (sec) { sec.hidden = !sec.querySelector('li[data-nom]:not([hidden])'); });
    });
}());

// Bouton « Copier le lien »
(function () {
    'use strict';
    Array.prototype.forEach.call(document.querySelectorAll('[data-copier]'), function (b) {
        b.addEventListener('click', function () {
            var t = b.getAttribute('data-copier');
            var fini = function () { var l = b.textContent; b.textContent = 'Copié'; setTimeout(function () { b.textContent = l; }, 1500); };
            if (navigator.clipboard) { navigator.clipboard.writeText(t).then(fini); }
        });
    });
}());

// Nouvelle inscription : « Reprendre » un cours d'une saison passée choisit la section sans recharger la page
(function () {
    'use strict';
    var sel = document.getElementById('f_section_id');
    if (!sel) { return; }
    Array.prototype.forEach.call(document.querySelectorAll('[data-choisir-section]'), function (a) {
        a.addEventListener('click', function (ev) {
            var v = a.getAttribute('data-choisir-section');
            if (!sel.querySelector('option[value="' + v + '"]')) { return; }
            ev.preventDefault();
            sel.value = v;
            sel.dispatchEvent(new Event('change', { bubbles: true }));
            Array.prototype.forEach.call(document.querySelectorAll('[data-choisir-section]'), function (b) { b.classList.toggle('choisi', b === a); });
            sel.focus();
        });
    });
}());

// Grille des présences : afficher d'abord les séances les plus récentes (défilement à droite)
(function () {
    'use strict';
    Array.prototype.forEach.call(document.querySelectorAll('[data-defiler-fin]'), function (c) { c.scrollLeft = c.scrollWidth; });
}());

// Ventilation d'une ligne bancaire : le reste à répartir se met tout seul sur la ligne dont on choisit la section
(function () {
    'use strict';
    var f = document.getElementById('form-ventilation');
    if (!f) { return; }
    var total = parseFloat(f.getAttribute('data-total')) || 0;
    var info = document.getElementById('reste-ventilation');
    var texte = info ? info.textContent : '';
    var montants = Array.prototype.slice.call(f.querySelectorAll('[data-montant-ventilation]'));
    var lire = function (i) { var v = parseFloat(String(i.value).replace(/\s/g, '').replace(',', '.')); return isNaN(v) ? 0 : Math.abs(v); };
    var reste = function (sauf) { return Math.round((total - montants.reduce(function (s, i) { return i === sauf ? s : s + lire(i); }, 0)) * 100) / 100; };
    var afficher = function () {
        if (!info) { return; }
        var r = reste(null);
        info.textContent = Math.abs(r) < 0.005 ? texte.replace(/ à répartir\.$/, ' : tout est réparti.') : texte + ' Reste ' + r.toFixed(2).replace('.', ',') + ' €.';
    };
    montants.forEach(function (m) {
        m.addEventListener('input', afficher);
        var ligne = m.closest('tr');
        var sel = ligne ? ligne.querySelector('select') : null;
        if (sel) {
            sel.addEventListener('change', function () {
                var r = reste(m);
                if (sel.value && m.value.trim() === '' && r > 0.005) {
                    m.value = r.toFixed(2).replace('.', ',');
                    afficher();
                }
            });
        }
    });
    afficher();
}());

// Photo de la carte PASS'Région : réduite dans le navigateur avant l'envoi (1600 px, JPEG), pour les téléphones aux photos très lourdes
(function () {
    'use strict';
    var champ = document.getElementById('f_carte_region_photo');
    if (!champ || !window.createImageBitmap || !window.DataTransfer || !HTMLCanvasElement.prototype.toBlob) { return; }
    champ.addEventListener('change', function () {
        var f = champ.files && champ.files[0];
        if (!f || !/^image\/(jpeg|png|webp|heic|heif)$/i.test(f.type)) { return; }
        createImageBitmap(f).then(function (img) {
            var k = Math.min(1, 1600 / Math.max(img.width, img.height));
            if (k === 1 && f.size < 1500000 && /jpeg/i.test(f.type)) { return; }
            var c = document.createElement('canvas');
            c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
            var ctx = c.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height); ctx.drawImage(img, 0, 0, c.width, c.height);
            c.toBlob(function (b) {
                if (!b || b.size >= f.size && /jpeg/i.test(f.type)) { return; }
                var dt = new DataTransfer();
                dt.items.add(new File([b], (f.name || 'carte').replace(/\.[^.]*$/, '') + '.jpg', { type: 'image/jpeg' }));
                champ.files = dt.files;
            }, 'image/jpeg', 0.82);
        }).catch(function () { /* format non lisible ici (HEIC hors Safari) : envoyé tel quel, réduit par le serveur si possible */ });
    });
}());

// Pièces jointes d'un mailing : dit avant l'ajout si le fichier choisi partira joint au mail ou en lien de téléchargement
// (même règle que le serveur : les plus petits d'abord, tant que le total reste sous le seuil).
(function () {
    'use strict';
    var champ = document.querySelector('[data-seuil-piece]');
    var sortie = document.getElementById('seuil-choix');
    if (!champ || !sortie) {
        return;
    }
    var seuil = parseInt(champ.getAttribute('data-seuil-piece'), 10) || 0;
    var max = parseInt(champ.getAttribute('data-max-piece'), 10) || 0;
    var deja = [];
    try { deja = JSON.parse(champ.getAttribute('data-tailles') || '[]'); } catch (e) { deja = []; }
    function taille(o) {
        return o >= 1048576 ? (o / 1048576).toFixed(1).replace('.', ',') + ' Mo' : Math.max(1, Math.round(o / 1024)) + ' Ko';
    }
    champ.addEventListener('change', function () {
        var f = champ.files && champ.files[0];
        if (!f) {
            sortie.textContent = '';
            return;
        }
        if (max && f.size > max) {
            sortie.textContent = f.name + ' (' + taille(f.size) + ') : trop lourd, ' + taille(max) + ' au plus.';
            return;
        }
        var tous = deja.map(function (x) { return { nom: x.nom, taille: x.taille, nouveau: false }; });
        tous.push({ nom: f.name, taille: f.size, nouveau: true });
        tous.sort(function (a, b) { return a.taille - b.taille; });
        var total = 0;
        var mode = '';
        var bascules = [];
        tous.forEach(function (x) {
            var joint = total + x.taille <= seuil;
            if (joint) {
                total += x.taille;
            }
            if (x.nouveau) {
                mode = joint ? 'joint' : 'lien';
            } else if (!joint) {
                bascules.push(x.nom);
            }
        });
        var avant = deja.slice().sort(function (a, b) { return a.taille - b.taille; });
        var t0 = 0;
        var liensAvant = [];
        avant.forEach(function (x) { if (t0 + x.taille <= seuil) { t0 += x.taille; } else { liensAvant.push(x.nom); } });
        var nouveauxLiens = bascules.filter(function (n) { return liensAvant.indexOf(n) < 0; });
        sortie.textContent = f.name + ' (' + taille(f.size) + ') partira '
            + (mode === 'joint' ? 'en pièce jointe.' : 'en lien de téléchargement (plus lourd que la place restante).')
            + (nouveauxLiens.length ? ' Attention : ' + nouveauxLiens.join(', ') + ' passera alors en lien.' : '');
    });
}());
