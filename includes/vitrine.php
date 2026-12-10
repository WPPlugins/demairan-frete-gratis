<?php
/**
 * A barra na vitrine. O PHP só enfileira o script (assets/frete-gratis.js, o build de apps/frete-gratis/vitrine) com o id
 * da loja e o endereço da API; o JavaScript pede a configuração à Demairan (meta, cores e textos do painel), lê o
 * carrinho pela Store API do WooCommerce e desenha a barra no carrinho (blocos ou clássico) e no mini-carrinho.
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		// Com a loja guardada não pergunta nada; sem ela, o status (em cache) decide. Sem conexão, nada vai para a página.
		$loja = get_option( DEMAIRAN_FRETE_GRATIS_OPCAO_LOJA );
		if ( ! $loja ) {
			$status = demairan_frete_gratis_status();
			$loja   = $status['conectada'] ? $status['lojaId'] : null;
		}
		if ( ! $loja ) {
			return;
		}
		// Em todas as páginas: o mini-carrinho do tema aparece fora do carrinho.
		wp_enqueue_script( 'demairan-frete-gratis', plugins_url( 'assets/frete-gratis.js', DEMAIRAN_FRETE_GRATIS_ARQUIVO ), array(), DEMAIRAN_FRETE_GRATIS_VERSAO, true );
		$config = array(
			'lojaId'      => $loja,
			'apiUrl'      => DEMAIRAN_FRETE_GRATIS_API,
			// Pelo rest_url, para funcionar também sem links permanentes (?rest_route=).
			'carrinhoUrl' => rest_url( 'wc/store/v1/cart' ),
		);
		wp_add_inline_script( 'demairan-frete-gratis', 'window.demairanFreteGratisWoo = ' . wp_json_encode( $config ) . ';', 'before' );
	}
);
