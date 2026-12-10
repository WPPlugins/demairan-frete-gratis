"use strict";
(() => {
  // src/api.ts
  var TEMPO_MAXIMO_MS = 5e3;
  var base = (apiUrl) => apiUrl.replace(/\/+$/, "");
  function prazo() {
    return typeof AbortSignal !== "undefined" && typeof AbortSignal.timeout === "function" ? AbortSignal.timeout(TEMPO_MAXIMO_MS) : void 0;
  }
  function configValida(c) {
    const o = c;
    return typeof o === "object" && o !== null && typeof o.meta === "number" && o.meta > 0 && typeof o.mensagemVazio === "string" && typeof o.mensagemFaltando === "string" && typeof o.mensagemAtingido === "string" && typeof o.corFundo === "string" && typeof o.corBarra === "string" && typeof o.corTexto === "string" && typeof o.noTopo === "boolean" && typeof o.noProduto === "boolean" && typeof o.noCarrinho === "boolean";
  }
  async function carregarConfig(apiUrl, lojaId, fetcher = fetch) {
    try {
      const resposta = await fetcher(
        `${base(apiUrl)}/vitrine/frete-gratis/config?lojaId=${encodeURIComponent(lojaId)}`,
        { signal: prazo() }
      );
      if (!resposta.ok) return null;
      const config2 = await resposta.json();
      return configValida(config2) ? config2 : null;
    } catch {
      return null;
    }
  }
  async function enviarEvento(apiUrl, lojaId, tipo, fetcher = fetch) {
    try {
      await fetcher(`${base(apiUrl)}/vitrine/frete-gratis/evento`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ lojaId, tipo }),
        keepalive: true,
        signal: prazo()
      });
    } catch {
    }
  }

  // src/regra.ts
  var emCentavos = (reais2) => Math.round(reais2 * 100);
  function reais(valor) {
    const centavos = Math.max(emCentavos(valor), 0);
    const inteiro = Math.floor(centavos / 100).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
    return `R$ ${inteiro},${String(centavos % 100).padStart(2, "0")}`;
  }
  function preencher(texto2, meta, subtotal) {
    const valores = /* @__PURE__ */ new Map([
      ["meta", reais(meta)],
      ["faltam", reais((emCentavos(meta) - emCentavos(subtotal)) / 100)]
    ]);
    return texto2.replace(
      /\{([^{}]+)\}/g,
      (inteiro, nome) => {
        var _a2;
        return (_a2 = valores.get(nome)) != null ? _a2 : inteiro;
      }
    );
  }
  function calcular(meta, subtotal, mensagens) {
    const sub = Number.isFinite(subtotal) ? emCentavos(subtotal) : 0;
    const alvo = emCentavos(meta);
    const preenchido = (texto2) => preencher(texto2, meta, sub / 100);
    if (sub <= 0)
      return {
        estado: "vazio",
        texto: preenchido(mensagens.vazio),
        percentual: 0
      };
    if (sub >= alvo)
      return {
        estado: "atingido",
        texto: preenchido(mensagens.atingido),
        percentual: 100
      };
    return {
      estado: "faltando",
      texto: preenchido(mensagens.faltando),
      percentual: Math.floor(sub * 100 / alvo)
    };
  }

  // src/barra.ts
  async function iniciarBarra(o) {
    try {
      const config2 = await carregarConfig(o.apiUrl, o.lojaId, o.fetcher);
      if (!config2) return () => {
      };
      let vez = 0;
      let ligada = true;
      const contar = (tipo) => {
        if (o.memoria.ja(tipo)) return;
        o.memoria.marcar(tipo);
        void enviarEvento(o.apiUrl, o.lojaId, tipo, o.fetcher);
      };
      const mostrar = (subtotal) => {
        if (!ligada || o.vigente && !o.vigente()) return;
        try {
          const barra = calcular(config2.meta, subtotal != null ? subtotal : 0, {
            vazio: config2.mensagemVazio,
            faltando: config2.mensagemFaltando,
            atingido: config2.mensagemAtingido
          });
          if (!o.pintor.pintar(barra, config2)) return;
          contar("vista");
          if (barra.estado === "atingido") contar("meta");
        } catch {
        }
      };
      const atualizar = async () => {
        const minha = ++vez;
        let subtotal = null;
        try {
          subtotal = await o.leitor.ler();
        } catch {
        }
        if (minha === vez) mostrar(subtotal);
      };
      let cancelar = () => {
      };
      try {
        cancelar = o.leitor.aoMudar((subtotal) => {
          vez++;
          mostrar(subtotal);
        });
      } catch {
      }
      await atualizar();
      return () => {
        ligada = false;
        vez++;
        try {
          cancelar();
        } catch {
        }
        try {
          o.pintor.limpar();
        } catch {
        }
      };
    } catch {
      return () => {
      };
    }
  }

  // src/dom/pintor.ts
  var ATRIBUTO = "data-demairan-frete";
  var COR = /^#[0-9a-fA-F]{6}$/;
  var cor = (valor, padrao) => COR.test(valor) ? valor : padrao;
  var MODELO = `
<style>
	:host { all: initial; display: block; width: 100%; }
	.faixa {
		box-sizing: border-box;
		width: 100%;
		padding: 6px 12px;
		background: var(--fundo);
		color: var(--texto);
		font: 14px/1.3 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
		text-align: center;
	}
	.texto { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	.trilho { height: 6px; margin-top: 4px; border-radius: 3px; background: rgba(0, 0, 0, 0.12); overflow: hidden; }
	.preenchimento { height: 100%; width: 0; background: var(--barra); transition: width 0.3s ease; }
	@media (prefers-reduced-motion: reduce) { .preenchimento { transition: none; } }
</style>
<div class="faixa">
	<div class="texto"></div>
	<div class="trilho" role="progressbar" aria-label="Progresso para frete gr\xE1tis" aria-valuemin="0" aria-valuemax="100"><div class="preenchimento"></div></div>
</div>`;
  function criarHospede(doc, lugar) {
    const host = doc.createElement("div");
    host.setAttribute(ATRIBUTO, lugar);
    host.attachShadow({ mode: "open" }).innerHTML = MODELO;
    return host;
  }
  function desenharBarra(host, barra, cores) {
    if (!host.shadowRoot) return;
    host.style.setProperty("--fundo", cor(cores.corFundo, "#F2F4F7"));
    host.style.setProperty("--barra", cor(cores.corBarra, "#101418"));
    host.style.setProperty("--texto", cor(cores.corTexto, "#101418"));
    const texto2 = host.shadowRoot.querySelector(".texto");
    if (texto2) texto2.textContent = barra.texto;
    const trilho = host.shadowRoot.querySelector(".trilho");
    trilho == null ? void 0 : trilho.setAttribute("aria-valuenow", String(barra.percentual));
    trilho == null ? void 0 : trilho.setAttribute("aria-valuetext", barra.texto);
    const preenchimento = host.shadowRoot.querySelector(".preenchimento");
    if (preenchimento) preenchimento.style.width = `${barra.percentual}%`;
  }
  function criarPintorDom(opcoes) {
    var _a2;
    const doc = (_a2 = opcoes.documento) != null ? _a2 : document;
    const hospedes = /* @__PURE__ */ new Map();
    let atual = null;
    let observador = null;
    let agendado = false;
    let recuperacao = null;
    let janela = 0;
    let movimentos = 0;
    const podeMover = () => {
      const agora = Date.now();
      if (agora - janela > 1e3) {
        janela = agora;
        movimentos = 0;
      }
      return ++movimentos <= 20;
    };
    const destino = (lugar) => {
      try {
        if (lugar === "topo") return doc.body;
        return lugar === "produto" ? opcoes.ancoras.produto() : opcoes.ancoras.carrinho();
      } catch {
        return null;
      }
    };
    const ligado = (lugar, config2) => lugar === "topo" ? config2.noTopo : lugar === "produto" ? config2.noProduto : config2.noCarrinho;
    function desenhar(host) {
      if (atual) desenharBarra(host, atual.barra, atual.config);
    }
    function criar(lugar) {
      const host = criarHospede(doc, lugar);
      hospedes.set(lugar, host);
      return host;
    }
    function retirar(lugar) {
      var _a3;
      (_a3 = hospedes.get(lugar)) == null ? void 0 : _a3.remove();
      hospedes.delete(lugar);
    }
    function garantir() {
      var _a3;
      if (!atual) return;
      for (const lugar of ["topo", "produto", "carrinho"]) {
        const alvo = ligado(lugar, atual.config) ? destino(lugar) : null;
        if (!alvo) {
          retirar(lugar);
          continue;
        }
        const host = (_a3 = hospedes.get(lugar)) != null ? _a3 : criar(lugar);
        if (host.parentElement !== alvo) {
          if (podeMover()) {
            alvo.prepend(host);
            desenhar(host);
          } else if (!recuperacao) {
            recuperacao = setTimeout(() => {
              recuperacao = null;
              garantir();
            }, 1e3);
          }
        }
      }
    }
    function agendar() {
      if (agendado) return;
      agendado = true;
      queueMicrotask(() => {
        agendado = false;
        garantir();
      });
    }
    return {
      pintar(barra, config2) {
        atual = { barra, config: config2 };
        if (!observador && doc.body) {
          observador = new MutationObserver(agendar);
          observador.observe(doc.body, { childList: true, subtree: true });
        }
        garantir();
        for (const host of hospedes.values()) desenhar(host);
        return [...hospedes.values()].some((host) => host.isConnected);
      },
      limpar() {
        atual = null;
        observador == null ? void 0 : observador.disconnect();
        observador = null;
        if (recuperacao) clearTimeout(recuperacao);
        recuperacao = null;
        for (const lugar of [...hospedes.keys()]) retirar(lugar);
      }
    };
  }

  // src/dom/montar.ts
  var API_PADRAO = "https://api.demairan.com.br";
  function apiDoScript(script = document.currentScript) {
    try {
      const origem = script instanceof HTMLScriptElement && script.src ? new URL(script.src).origin : null;
      return origem && origem !== "null" ? origem : null;
    } catch {
      return null;
    }
  }
  function memoriaDaSessao(lojaId, storage) {
    const prefixo = `demairan-frete:${lojaId}:`;
    const naPagina = /* @__PURE__ */ new Set();
    let guarda = null;
    try {
      guarda = storage != null ? storage : window.sessionStorage;
    } catch {
      guarda = null;
    }
    return {
      ja(chave) {
        try {
          if ((guarda == null ? void 0 : guarda.getItem(prefixo + chave)) === "1") return true;
        } catch {
        }
        return naPagina.has(chave);
      },
      marcar(chave) {
        naPagina.add(chave);
        try {
          guarda == null ? void 0 : guarda.setItem(prefixo + chave, "1");
        } catch {
        }
      }
    };
  }
  var pronto = (doc) => doc.readyState !== "loading" ? Promise.resolve() : new Promise(
    (ok) => doc.addEventListener("DOMContentLoaded", () => ok(), { once: true })
  );
  async function montar(adaptador, janela = window) {
    var _a2, _b2;
    const sozinho = () => {
    };
    try {
      const guarda = janela;
      if (guarda.__demairanFreteGratis) return sozinho;
      const apiUrl = (_b2 = (_a2 = adaptador.apiUrl) != null ? _a2 : apiDoScript(janela.document.currentScript)) != null ? _b2 : API_PADRAO;
      const lojaId = adaptador.lojaId();
      if (!lojaId) return sozinho;
      guarda.__demairanFreteGratis = true;
      await pronto(janela.document);
      const desligar = await iniciarBarra({
        apiUrl,
        lojaId,
        leitor: adaptador.carrinho,
        pintor: criarPintorDom({
          ancoras: adaptador.ancoras,
          documento: janela.document
        }),
        memoria: memoriaDaSessao(lojaId, void 0)
      });
      let desligado = false;
      return () => {
        if (desligado) return;
        desligado = true;
        desligar();
        guarda.__demairanFreteGratis = false;
      };
    } catch {
      return sozinho;
    }
  }

  // src/woocommerce/ancoras.ts
  var SELETORES_CARRINHO = [
    ".wc-block-cart",
    ".woocommerce-cart-form",
    ".wc-block-mini-cart__drawer .wc-block-mini-cart__items",
    ".wc-block-mini-cart__drawer",
    ".widget_shopping_cart_content"
  ];
  function criarAncorasWoo(doc = document) {
    return {
      // O formulário de compra da página de produto (produto simples e variável).
      produto: () => doc.querySelector("form.cart"),
      carrinho: () => {
        for (const seletor of SELETORES_CARRINHO) {
          const alvo = doc.querySelector(seletor);
          if (alvo) return alvo;
        }
        return null;
      }
    };
  }

  // src/woocommerce/carrinho.ts
  var CARRINHO_PADRAO = "/wp-json/wc/store/v1/cart";
  var EVENTOS_JQUERY = [
    "added_to_cart",
    "removed_from_cart",
    "wc_fragments_refreshed",
    "updated_cart_totals",
    "updated_wc_div"
  ];
  var EVENTOS_BLOCOS = [
    "wc-blocks_added_to_cart",
    "wc-blocks_removed_from_cart"
  ];
  function subtotalDe(carrinho) {
    var _a2;
    const totais = carrinho == null ? void 0 : carrinho.totals;
    if (!totais) return null;
    const itens = totais.total_items;
    if (typeof itens !== "string" && typeof itens !== "number") return null;
    if (typeof itens === "string" && !itens.trim()) return null;
    const bruto = Number(itens);
    const casas = (_a2 = totais.currency_minor_unit) != null ? _a2 : 2;
    if (!Number.isFinite(bruto) || typeof casas !== "number" || casas < 0)
      return null;
    return bruto / 10 ** casas;
  }
  function criarLeitorWoo(opcoes = {}) {
    var _a2, _b2, _c, _d;
    const janela = (_a2 = opcoes.janela) != null ? _a2 : window;
    const url = (_b2 = opcoes.carrinhoUrl) != null ? _b2 : CARRINHO_PADRAO;
    const atrasoMs = (_c = opcoes.atrasoMs) != null ? _c : 150;
    const prazoMs = (_d = opcoes.prazoMs) != null ? _d : 8e3;
    const ler = async () => {
      var _a3;
      const controle = new AbortController();
      let tempo;
      const prazo2 = new Promise((_, rejeitar) => {
        tempo = setTimeout(() => {
          controle.abort();
          rejeitar(new Error("prazo"));
        }, prazoMs);
      });
      try {
        const buscar = (_a3 = opcoes.fetcher) != null ? _a3 : janela.fetch.bind(janela);
        const leitura = (async () => {
          const resposta = await buscar(url, {
            credentials: "same-origin",
            headers: { Accept: "application/json" },
            signal: controle.signal
          });
          if (!resposta.ok) return null;
          return subtotalDe(await resposta.json());
        })();
        leitura.catch(() => {
        });
        return await Promise.race([leitura, prazo2]);
      } catch {
        return null;
      } finally {
        clearTimeout(tempo);
      }
    };
    return {
      ler,
      aoMudar(ouvinte) {
        let cancelado = false;
        let tempo = null;
        let emCurso = false;
        let pendente = false;
        const desligar = [];
        const rodar = async () => {
          if (emCurso) {
            pendente = true;
            return;
          }
          emCurso = true;
          try {
            const subtotal = await ler();
            if (subtotal !== null && !cancelado) ouvinte(subtotal);
          } finally {
            emCurso = false;
            if (pendente && !cancelado) {
              pendente = false;
              void rodar();
            }
          }
        };
        const agendar = () => {
          if (cancelado) return;
          if (tempo) clearTimeout(tempo);
          tempo = setTimeout(() => {
            tempo = null;
            void rodar();
          }, atrasoMs);
        };
        const corpo = janela.document.body;
        for (const evento of EVENTOS_BLOCOS) {
          corpo.addEventListener(evento, agendar);
          desligar.push(() => corpo.removeEventListener(evento, agendar));
        }
        let jqueryLigado = false;
        let wpLigado = false;
        const ligarBibliotecas = () => {
          var _a3;
          if (cancelado) return;
          try {
            const $ = janela.jQuery;
            if (!jqueryLigado && typeof $ === "function") {
              const nomes = EVENTOS_JQUERY.join(" ");
              $(corpo).on(nomes, agendar);
              jqueryLigado = true;
              desligar.push(() => $(corpo).off(nomes, agendar));
            }
          } catch {
          }
          try {
            const data = (_a3 = janela.wp) == null ? void 0 : _a3.data;
            if (!wpLigado && data && typeof data.subscribe === "function") {
              const totais = () => {
                var _a4, _b3, _c2;
                try {
                  return JSON.stringify(
                    (_c2 = (_b3 = (_a4 = data.select("wc/store/cart")) == null ? void 0 : _a4.getCartTotals) == null ? void 0 : _b3.call(_a4)) != null ? _c2 : null
                  );
                } catch {
                  return "null";
                }
              };
              let anterior = totais();
              const soltar = data.subscribe(() => {
                const agora = totais();
                if (agora === anterior) return;
                anterior = agora;
                agendar();
              });
              wpLigado = true;
              desligar.push(soltar);
            }
          } catch {
          }
        };
        ligarBibliotecas();
        if (janela.document.readyState !== "complete") {
          janela.addEventListener("load", ligarBibliotecas, { once: true });
          desligar.push(
            () => janela.removeEventListener("load", ligarBibliotecas)
          );
        }
        return () => {
          cancelado = true;
          if (tempo) clearTimeout(tempo);
          for (const f of desligar.splice(0)) {
            try {
              f();
            } catch {
            }
          }
        };
      }
    };
  }

  // src/woocommerce/loja.ts
  var GLOBAL_WOO = "demairanFreteGratisWoo";
  var texto = (valor) => typeof valor === "string" && valor.trim() ? valor.trim() : null;
  function configDaPagina(janela = window) {
    try {
      const bruto = janela[GLOBAL_WOO];
      const lojaId = texto(bruto == null ? void 0 : bruto.lojaId);
      if (!lojaId) return null;
      return {
        lojaId,
        apiUrl: texto(bruto == null ? void 0 : bruto.apiUrl),
        carrinhoUrl: texto(bruto == null ? void 0 : bruto.carrinhoUrl)
      };
    } catch {
      return null;
    }
  }

  // src/woocommerce/main.ts
  var config = configDaPagina();
  var _a, _b;
  void montar({
    lojaId: () => {
      var _a2;
      return (_a2 = config == null ? void 0 : config.lojaId) != null ? _a2 : null;
    },
    carrinho: criarLeitorWoo({ carrinhoUrl: (_a = config == null ? void 0 : config.carrinhoUrl) != null ? _a : void 0 }),
    ancoras: criarAncorasWoo(),
    // Nunca a origem do script: ela é a loja, não a API.
    apiUrl: (_b = config == null ? void 0 : config.apiUrl) != null ? _b : API_PADRAO
  });
})();
