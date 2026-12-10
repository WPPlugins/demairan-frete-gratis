<?php
/**
 * Plugin Name:       Demairan Frete Grátis
 * Plugin URI:        https://demairan.com.br/frete-gratis
 * Description:       Barra de frete grátis no carrinho e no mini-carrinho: mostra ao cliente quanto falta para ganhar o frete grátis e incentiva a colocar mais um item.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Demairan
 * Author URI:        https://demairan.com.br
 * License:           GPL-2.0-or-later
 * Text Domain:       demairan-frete-gratis
 * WC requires at least: 8.0
 *
 * A conexão usa a autorização do próprio WooCommerce (/wc-auth/v1/authorize): o administrador libera as chaves da
 * REST API para a Demairan, que lê a regra de frete grátis e cadastra o webhook de pedido. Este plugin guarda uma chave
 * própria (gerada na ativação, diferente da do plugin do Avise-me) com que assina os pedidos à API da Demairan: status,
 * "Abrir painel" e desconectar. A mensagem assinada leva o app ("frete-gratis").
 */

defined( 'ABSPATH' ) || exit;

define( 'DEMAIRAN_FRETE_GRATIS_VERSAO', '0.1.0' );
define( 'DEMAIRAN_FRETE_GRATIS_ARQUIVO', __FILE__ );

// Endereço da API da Demairan. Para testes, defina DEMAIRAN_FRETE_GRATIS_API no wp-config.php.
if ( ! defined( 'DEMAIRAN_FRETE_GRATIS_API' ) ) {
	define( 'DEMAIRAN_FRETE_GRATIS_API', 'https://api.demairan.com.br' );
}

// O app na Demairan: vai na conexão, nos pedidos assinados e na mensagem da assinatura.
const DEMAIRAN_FRETE_GRATIS_APP = 'frete-gratis';

const DEMAIRAN_FRETE_GRATIS_OPCAO_SEGREDO   = 'demairan_frete_gratis_segredo';
const DEMAIRAN_FRETE_GRATIS_OPCAO_LOJA      = 'demairan_frete_gratis_loja';
const DEMAIRAN_FRETE_GRATIS_OPCAO_CONSENTIU = 'demairan_frete_gratis_consentiu';
const DEMAIRAN_FRETE_GRATIS_TRANSIENT       = 'demairan_frete_gratis_status';

/**
 * O administrador clicou em "Conectar à Demairan". Só depois disso o plugin fala com a API da Demairan (diretriz 7 do
 * WordPress.org: nada de contato com servidor externo sem consentimento).
 */
function demairan_frete_gratis_consentiu() {
	return (bool) get_option( DEMAIRAN_FRETE_GRATIS_OPCAO_CONSENTIU ) || (bool) get_option( DEMAIRAN_FRETE_GRATIS_OPCAO_LOJA );
}

/**
 * O endereço da loja como a API da Demairan espera: https, host em minúsculas e sem barra no fim. Null se a loja não
 * usa HTTPS (a Demairan só conecta lojas com HTTPS).
 */
function demairan_frete_gratis_site() {
	$partes = wp_parse_url( home_url() );
	if ( empty( $partes['host'] ) || ( $partes['scheme'] ?? '' ) !== 'https' || ! empty( $partes['port'] ) ) {
		return null;
	}
	return 'https://' . strtolower( $partes['host'] ) . rtrim( $partes['path'] ?? '', '/' );
}

/** A chave do plugin, gerada uma vez. Vai para a Demairan na conexão. */
function demairan_frete_gratis_segredo() {
	$segredo = get_option( DEMAIRAN_FRETE_GRATIS_OPCAO_SEGREDO );
	if ( ! $segredo ) {
		$segredo = wp_generate_password( 48, false, false );
		update_option( DEMAIRAN_FRETE_GRATIS_OPCAO_SEGREDO, $segredo, false );
	}
	return $segredo;
}

/**
 * Os parâmetros assinados de um pedido do plugin: site, ts, app e sig = HMAC-SHA256 de "{site}\n{ts}\n{app}" com a
 * chave do plugin.
 */
function demairan_frete_gratis_assinatura() {
	$site = demairan_frete_gratis_site();
	if ( ! $site ) {
		return null;
	}
	$ts = time();
	return array(
		'site' => $site,
		'ts'   => $ts,
		'app'  => DEMAIRAN_FRETE_GRATIS_APP,
		'sig'  => hash_hmac( 'sha256', $site . "\n" . $ts . "\n" . DEMAIRAN_FRETE_GRATIS_APP, demairan_frete_gratis_segredo() ),
	);
}

/**
 * Consulta na Demairan se o app está instalado na loja e guarda o id dela (a barra usa). Guarda a resposta por 12 horas
 * para não perguntar a cada página.
 */
function demairan_frete_gratis_status( $forcar = false ) {
	$cache = get_transient( DEMAIRAN_FRETE_GRATIS_TRANSIENT );
	if ( ! $forcar && is_array( $cache ) ) {
		return $cache;
	}
	$status = array( 'conectada' => false, 'lojaId' => null );
	// Antes de o administrador conectar, não pergunta nada à Demairan.
	if ( ! demairan_frete_gratis_consentiu() ) {
		return $status;
	}
	$assinatura = demairan_frete_gratis_assinatura();
	if ( $assinatura ) {
		$resposta = wp_remote_get( add_query_arg( $assinatura, DEMAIRAN_FRETE_GRATIS_API . '/woocommerce/status' ), array( 'timeout' => 10 ) );
		if ( ! is_wp_error( $resposta ) && 200 === wp_remote_retrieve_response_code( $resposta ) ) {
			$corpo  = json_decode( wp_remote_retrieve_body( $resposta ), true );
			$status = array(
				'conectada' => ! empty( $corpo['conectada'] ),
				'lojaId'    => isset( $corpo['lojaId'] ) ? sanitize_text_field( $corpo['lojaId'] ) : null,
			);
		} elseif ( is_wp_error( $resposta ) ) {
			// Sem resposta da Demairan: mantém o que já sabia, por pouco tempo.
			$status = array(
				'conectada' => (bool) get_option( DEMAIRAN_FRETE_GRATIS_OPCAO_LOJA ),
				'lojaId'    => get_option( DEMAIRAN_FRETE_GRATIS_OPCAO_LOJA ) ?: null,
			);
			set_transient( DEMAIRAN_FRETE_GRATIS_TRANSIENT, $status, 10 * MINUTE_IN_SECONDS );
			return $status;
		}
	}
	if ( $status['conectada'] && $status['lojaId'] ) {
		update_option( DEMAIRAN_FRETE_GRATIS_OPCAO_LOJA, $status['lojaId'], false );
		set_transient( DEMAIRAN_FRETE_GRATIS_TRANSIENT, $status, 12 * HOUR_IN_SECONDS );
	} else {
		// "Não conectada" vale só 1 minuto: a conexão termina no painel da Demairan, sem voltar ao WordPress, e a barra
		// tem de aparecer logo depois dela.
		delete_option( DEMAIRAN_FRETE_GRATIS_OPCAO_LOJA );
		set_transient( DEMAIRAN_FRETE_GRATIS_TRANSIENT, $status, MINUTE_IN_SECONDS );
	}
	return $status;
}

register_activation_hook( __FILE__, 'demairan_frete_gratis_segredo' );

require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/vitrine.php';

// A Demairan confere se o plugin está ativo na loja (diagnóstico do painel).
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'demairan-frete-gratis/v1',
			'/status',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => function () {
					return array( 'versao' => DEMAIRAN_FRETE_GRATIS_VERSAO );
				},
			)
		);
	}
);

// Compatível com os pedidos em tabelas próprias (HPOS: o plugin não lê pedidos) e com o carrinho e o checkout em blocos
// (a barra lê o carrinho pela Store API).
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', DEMAIRAN_FRETE_GRATIS_ARQUIVO, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', DEMAIRAN_FRETE_GRATIS_ARQUIVO, true );
		}
	}
);
