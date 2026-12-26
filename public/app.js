(function () {
  "use strict";

  // 1. Alternância de modo claro/noturno persistida em localStorage.
  const btnTema = document.getElementById("btn-alternar-tema");
  if (btnTema) {
    btnTema.addEventListener("click", function () {
      const html = document.documentElement;
      const atual = html.getAttribute("data-theme") === "dark" ? "dark" : "light";
      const proximo = atual === "dark" ? "light" : "dark";
      html.setAttribute("data-theme", proximo);
      try {
        localStorage.setItem("ponto_tema", proximo);
      } catch (_) {}
      btnTema.textContent = proximo === "dark" ? "Claro" : "Noturno";
    });

    const inicial = document.documentElement.getAttribute("data-theme") === "dark";
    btnTema.textContent = inicial ? "Claro" : "Noturno";
  }

  // 2. Relógio ao vivo na tela de registro de ponto.
  const relogio = document.getElementById("relogio-ao-vivo");
  if (relogio) {
    const atualizar = function () {
      const agora = new Date();
      relogio.textContent = agora.toLocaleTimeString("pt-BR");
    };
    atualizar();
    setInterval(atualizar, 1000);
  }

  // 3. Geolocalização inteligente: evita pedir permissão em todo carregamento
  // e usa fallback de rede/Wi-Fi quando alta precisão falha no macOS/desktop.
  const CHAVE_CACHE_GPS = "ponto_gps_cache";
  const TTL_CACHE_MS = 3 * 60 * 1000;
  let permissaoNegada = false;
  let capturandoGps = false;

  const statusGps = document.getElementById("gps-status");
  const inputLat = document.getElementById("input-lat");
  const inputLng = document.getElementById("input-lng");
  const inputPrecisao = document.getElementById("input-precisao");
  const formPonto = document.getElementById("form-ponto");

  function lerCacheGps() {
    try {
      const bruto = sessionStorage.getItem(CHAVE_CACHE_GPS);
      if (!bruto) return null;
      const dados = JSON.parse(bruto);
      if (!dados || typeof dados.ts !== "number") return null;
      if (Date.now() - dados.ts > TTL_CACHE_MS) return null;
      if (!dados.lat || !dados.lng) return null;
      return dados;
    } catch (_) {
      return null;
    }
  }

  function salvarCacheGps(lat, lng, acc) {
    try {
      sessionStorage.setItem(
        CHAVE_CACHE_GPS,
        JSON.stringify({ lat: lat, lng: lng, acc: acc, ts: Date.now() })
      );
    } catch (_) {}
  }

  function aplicarCoordenadas(lat, lng, acc, destinoLat, destinoLng, destinoPrecisao, elementoStatus, origemCache) {
    if (destinoLat) destinoLat.value = lat;
    if (destinoLng) destinoLng.value = lng;
    if (destinoPrecisao) destinoPrecisao.value = String(acc);

    if (elementoStatus) {
      const sufixo = origemCache ? " (em cache recente)" : "";
      elementoStatus.textContent =
        "Localização capturada: " + lat + ", " + lng + " (precisão ~" + acc + " m)" + sufixo;
    }
  }

  function detectarDispositivoNavegador() {
    const ua = navigator.userAgent || "";
    const platform = navigator.platform || "";
    const toque = navigator.maxTouchPoints || 0;

    let so = "Outro";
    if (/iPhone|iPad|iPod/i.test(ua) || (platform === "MacIntel" && toque > 1)) {
      so = "iPhone / iPad (iOS)";
    } else if (/Android/i.test(ua)) {
      so = "Android";
    } else if (/Macintosh|Mac OS X/i.test(ua)) {
      so = "macOS";
    } else if (/Windows/i.test(ua)) {
      so = "Windows";
    } else if (/Linux/i.test(ua)) {
      so = "Linux";
    }

    let navegador = "Navegador";
    if (/Edg\//i.test(ua)) {
      navegador = "Edge";
    } else if (/OPR\/|Opera/i.test(ua)) {
      navegador = "Opera";
    } else if (navigator.brave && typeof navigator.brave.isBrave === "function") {
      navegador = "Brave";
    } else if (/Firefox\//i.test(ua)) {
      navegador = "Firefox";
    } else if (/Chrome\/|CriOS\//i.test(ua)) {
      navegador = "Chrome";
    } else if (/Safari\//i.test(ua)) {
      navegador = "Safari";
    }

    const passos = [];
    if (so === "iPhone / iPad (iOS)") {
      passos.push("Abra Ajustes → Privacidade e Segurança → Serviços de Localização e ative a chave.");
      passos.push("Toque em " + navegador + ", escolha \"Durante o Uso\" e ative \"Localização Precisa\".");
      passos.push("Volte aqui e clique em \"Capturar / Atualizar GPS\".");
    } else if (so === "Android") {
      passos.push("Ative \"Localização\" no painel rápido ou em Configurações → Localização.");
      passos.push("No " + navegador + ", toque no ícone de ajustes/cadeado na barra de endereço → Permissões → Localização → Permitir.");
      passos.push("Recarregue a página ou clique em \"Capturar / Atualizar GPS\".");
    } else if (so === "macOS") {
      passos.push("Mantenha o Wi-Fi ligado (mesmo usando cabo Ethernet): o Mac usa redes Wi-Fi próximas para se localizar.");
      passos.push("Abra Ajustes do Sistema → Privacidade e Segurança → Serviços de Localização e confirme que o " + navegador + " está marcado.");
      passos.push("Na barra de endereço do " + navegador + " (prefira http://localhost:8080), libere a permissão de Localização e clique em \"Capturar / Atualizar GPS\".");
    } else if (so === "Windows") {
      passos.push("Abra Configurações → Privacidade e segurança → Localização e ative o acesso para aplicativos e navegador.");
      passos.push("No " + navegador + ", clique no ícone de cadeado/ajustes na barra de endereço e permita \"Localização\".");
      passos.push("Clique em \"Capturar / Atualizar GPS\" (em desktop sem Wi-Fi, o gestor pode autorizar o IP da rede).");
    } else {
      passos.push("Verifique se a localização está permitida nas configurações do sistema e na barra de endereço do " + navegador + ".");
      passos.push("Se usar VPN/proxy ou apenas cabo de rede, desative a VPN ou peça ao gestor para autorizar o IP da empresa na modalidade Presencial.");
    }

    return { so: so, navegador: navegador, passos: passos };
  }

  function preencherDicasGps() {
    const info = detectarDispositivoNavegador();
    const blocos = document.querySelectorAll("[data-dicas-gps-conteudo]");
    blocos.forEach(function (bloco) {
      bloco.innerHTML = "";
      const cab = document.createElement("p");
      cab.style.margin = "0.25rem 0 0.45rem";
      const badge = document.createElement("strong");
      badge.textContent = "Detectado: " + info.so + " · " + info.navegador;
      cab.appendChild(badge);
      bloco.appendChild(cab);

      const ol = document.createElement("ol");
      ol.style.margin = "0 0 0.25rem";
      info.passos.forEach(function (texto) {
        const li = document.createElement("li");
        li.textContent = texto;
        ol.appendChild(li);
      });
      bloco.appendChild(ol);
    });
  }

  function abrirDicasGpsProximo(elementoStatus) {
    if (!elementoStatus) return;
    const container = elementoStatus.parentElement || document;
    const details = container.querySelector("details[data-dicas-gps]");
    if (details) {
      details.open = true;
    }
  }

  function mostrarErroGps(err, elementoStatus) {
    if (!elementoStatus) return;

    if (err && err.code === 1) {
      permissaoNegada = true;
      elementoStatus.textContent =
        "Permissão de localização bloqueada. Siga o passo a passo abaixo para liberar neste aparelho.";
    } else if (err && err.code === 2) {
      elementoStatus.textContent =
        "Localização indisponível no momento. Verifique as dicas abaixo (em desktop na empresa, a validação por IP autorizado cobre o Presencial).";
    } else if (err && err.code === 3) {
      elementoStatus.textContent =
        "Tempo esgotado ao buscar a localização. Veja as dicas abaixo ou clique em \"Capturar / Atualizar GPS\" para tentar novamente.";
    } else {
      elementoStatus.textContent =
        "Não foi possível obter a localização (" + ((err && err.message) || "erro desconhecido") + "). O registro seguirá para conferência do gestor.";
    }

    abrirDicasGpsProximo(elementoStatus);
  }

  function capturarGps(destinoLat, destinoLng, destinoPrecisao, elementoStatus, aoFinalizar) {
    const finalizar = typeof aoFinalizar === "function" ? aoFinalizar : function () {};

    if (!("geolocation" in navigator)) {
      if (elementoStatus) {
        elementoStatus.textContent = "Seu navegador não suporta geolocalização.";
      }
      finalizar(false);
      return;
    }

    if (!window.isSecureContext) {
      if (elementoStatus) {
        elementoStatus.textContent =
          "A geolocalização exige HTTPS ou http://localhost:8080 (contexto seguro).";
      }
      finalizar(false);
      return;
    }

    if (capturandoGps) {
      finalizar(false);
      return;
    }

    capturandoGps = true;
    if (elementoStatus) {
      elementoStatus.textContent = "Capturando localização do navegador...";
    }

    const aoSucesso = function (pos) {
      capturandoGps = false;
      permissaoNegada = false;
      const lat = pos.coords.latitude.toFixed(6);
      const lng = pos.coords.longitude.toFixed(6);
      const acc = Math.round(pos.coords.accuracy || 0);

      salvarCacheGps(lat, lng, acc);
      aplicarCoordenadas(lat, lng, acc, destinoLat, destinoLng, destinoPrecisao, elementoStatus, false);
      finalizar(true);
    };

    const aoErroFinal = function (err) {
      capturandoGps = false;
      mostrarErroGps(err, elementoStatus);
      finalizar(false);
    };

    navigator.geolocation.getCurrentPosition(
      aoSucesso,
      function (err) {
        // Fallback automático para localização via Wi-Fi/rede (comum no macOS/desktop)
        if (err && (err.code === 2 || err.code === 3)) {
          if (elementoStatus) {
            elementoStatus.textContent = "Tentando localização aproximada (Wi-Fi/rede)...";
          }
          navigator.geolocation.getCurrentPosition(
            aoSucesso,
            aoErroFinal,
            { enableHighAccuracy: false, timeout: 20000, maximumAge: 300000 }
          );
          return;
        }
        aoErroFinal(err);
      },
      { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 }
    );
  }

  preencherDicasGps();

  if (inputLat && inputLng) {
    if (!window.isSecureContext && statusGps) {
      statusGps.textContent =
        "A geolocalização exige HTTPS ou http://localhost:8080 (contexto seguro).";
    } else {
      const cache = lerCacheGps();
      if (cache) {
        aplicarCoordenadas(cache.lat, cache.lng, cache.acc, inputLat, inputLng, inputPrecisao, statusGps, true);
      } else if (navigator.permissions && typeof navigator.permissions.query === "function") {
        navigator.permissions
          .query({ name: "geolocation" })
          .then(function (resultado) {
            if (resultado.state === "granted") {
              capturarGps(inputLat, inputLng, inputPrecisao, statusGps);
            } else if (resultado.state === "denied") {
              mostrarErroGps({ code: 1 }, statusGps);
            } else if (statusGps) {
              statusGps.textContent =
                "Localização ainda não capturada. Clique em \"Capturar / Atualizar GPS\" ou em \"Registrar\".";
            }
          })
          .catch(function () {
            if (statusGps) {
              statusGps.textContent =
                "Localização ainda não capturada. Clique em \"Capturar / Atualizar GPS\" ou em \"Registrar\".";
            }
          });
      }
    }

    const btnRecarregarGps = document.getElementById("btn-recarregar-gps");
    if (btnRecarregarGps) {
      btnRecarregarGps.addEventListener("click", function () {
        permissaoNegada = false;
        capturarGps(inputLat, inputLng, inputPrecisao, statusGps);
      });
    }

    if (formPonto) {
      formPonto.addEventListener("submit", function (event) {
        const semCoordenadas = !inputLat.value || !inputLng.value;
        if (semCoordenadas && !permissaoNegada && formPonto.dataset.gpsTentado !== "1") {
          event.preventDefault();
          const btnSubmit = formPonto.querySelector('button[type="submit"]');
          if (btnSubmit) {
            btnSubmit.disabled = true;
          }
          capturarGps(inputLat, inputLng, inputPrecisao, statusGps, function () {
            formPonto.dataset.gpsTentado = "1";
            if (btnSubmit) {
              btnSubmit.disabled = false;
            }
            formPonto.submit();
          });
        }
      });
    }
  }

  // 4. Exibe campo de cliente/observação apenas quando a modalidade exige (Atendimento).
  const selectLocal = document.getElementById("select-local-trabalho");
  const blocoObs = document.getElementById("bloco-observacao-atendimento");
  const inputObs = document.getElementById("input-observacao-atendimento");

  function atualizarModalidade() {
    if (!selectLocal || !blocoObs) return;
    const option = selectLocal.options[selectLocal.selectedIndex];
    const exigeObs = option && option.getAttribute("data-exige-obs") === "1";
    blocoObs.classList.toggle("oculto", !exigeObs);
    if (inputObs) {
      inputObs.required = Boolean(exigeObs);
    }
  }

  if (selectLocal) {
    selectLocal.addEventListener("change", atualizarModalidade);
    atualizarModalidade();
  }

  // 5. Botões auxiliares no cadastro de locais (Admin): GPS atual e IP atual.
  const btnLocalAtualAdmin = document.getElementById("btn-admin-gps");
  if (btnLocalAtualAdmin) {
    btnLocalAtualAdmin.addEventListener("click", function () {
      permissaoNegada = false;
      capturarGps(
        document.getElementById("admin-lat"),
        document.getElementById("admin-lng"),
        null,
        document.getElementById("admin-gps-msg")
      );
    });
  }

  const btnMeuIpAdmin = document.getElementById("btn-admin-meu-ip");
  const inputAdminIps = document.getElementById("admin-ips");
  if (btnMeuIpAdmin && inputAdminIps) {
    btnMeuIpAdmin.addEventListener("click", function () {
      const ip = (btnMeuIpAdmin.getAttribute("data-ip") || "").trim();
      if (!ip) return;
      const atuais = inputAdminIps.value
        .split(/[\s,;]+/)
        .map(function (v) { return v.trim(); })
        .filter(Boolean);
      if (atuais.indexOf(ip) === -1) {
        atuais.push(ip);
        inputAdminIps.value = atuais.join(",");
      }
    });
  }
})();
