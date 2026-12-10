<?php
/**
 * Página do plugin no admin (WooCommerce > Frete grátis): conectar à Demairan, abrir o painel e desconectar.
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'woocommerce', 'Frete grátis', 'Frete grátis', 'manage_woocommerce', 'demairan-frete-gratis', 'demairan_frete_gratis_pagina' );
	},
	60
);

// Link "Configurações" na lista de plugins.
add_filter(
	'plugin_action_links_' . plugin_basename( DEMAIRAN_FRETE_GRATIS_ARQUIVO ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=demairan-frete-gratis' ) ) . '">Configurações</a>' );
		return $links;
	}
);

function demairan_frete_gratis_pagina() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$site   = demairan_frete_gratis_site();
	$status = $site && demairan_frete_gratis_consentiu() ? demairan_frete_gratis_status( true ) : array( 'conectada' => false );
	?>
	<div class="wrap">
		<h1>Barra de frete grátis</h1>
		<p>A barra aparece no carrinho e no mini-carrinho e mostra ao cliente quanto falta para ganhar o frete grátis.</p>
		<?php if ( isset( $_GET['desconectado'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success"><p>A Barra de frete grátis foi desconectada da Demairan.</p></div>
		<?php endif; ?>
		<?php if ( isset( $_GET['falha_desconectar'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-error"><p>Não foi possível falar com a Demairan para desconectar. Nada foi apagado; tente de novo em alguns minutos.</p></div>
		<?php endif; ?>

		<?php if ( ! $site ) : ?>
			<div class="notice notice-error inline">
				<p><strong>A loja precisa de HTTPS.</strong> A Demairan só conecta lojas com endereço em https://. Ative o certificado SSL na hospedagem e confira o endereço em Configurações &gt; Geral.</p>
			</div>
		<?php elseif ( ! class_exists( 'WooCommerce' ) ) : ?>
			<div class="notice notice-error inline"><p>Ative o WooCommerce para usar a Barra de frete grátis.</p></div>
		<?php elseif ( $status['conectada'] ) : ?>
			<p><span class="dashicons dashicons-yes-alt" style="color:#008a20"></span> <strong>Conectado à Demairan.</strong> A barra aparece no carrinho assim que estiver ligada no painel.</p>
			<p>
				<a class="button button-primary" target="_blank" rel="noopener" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=demairan_frete_gratis_painel' ), 'demairan_frete_gratis_painel' ) ); ?>">Abrir o painel da Demairan</a>
			</p>
			<p>No painel você define a meta do frete grátis, as cores e os textos da barra e acompanha o resultado.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Desconectar a Barra de frete grátis da Demairan? A barra sai da vitrine e o app é cancelado.');">
				<input type="hidden" name="action" value="demairan_frete_gratis_desconectar" />
				<?php wp_nonce_field( 'demairan_frete_gratis_desconectar' ); ?>
				<button type="submit" class="button-link button-link-delete">Desconectar da Demairan</button>
			</form>
		<?php else : ?>
			<p>Conecte a loja para começar. O WooCommerce vai pedir sua autorização para a Demairan ler as regras de frete e os pedidos (para sugerir a meta e mostrar o resultado da barra).</p>
			<p>Ao conectar, o endereço e o nome da loja vão para a Demairan (api.demairan.com.br). Antes disso, o plugin não envia nada. Veja os <a href="https://demairan.com.br/termos/" target="_blank" rel="noopener">Termos de Uso</a> e a <a href="https://demairan.com.br/privacidade/" target="_blank" rel="noopener">Política de Privacidade</a>.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="demairan_frete_gratis_conectar" />
				<?php wp_nonce_field( 'demairan_frete_gratis_conectar' ); ?>
				<button type="submit" class="button button-primary button-hero">Conectar à Demairan</button>
			</form>
			<?php if ( demairan_frete_gratis_consentiu() ) : ?>
				<p>Restou uma conexão anterior nesta loja (por exemplo, depois de uma desconexão que falhou). Você pode removê-la:</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="demairan_frete_gratis_desconectar" />
					<?php wp_nonce_field( 'demairan_frete_gratis_desconectar' ); ?>
					<button type="submit" class="button-link button-link-delete">Remover a conexão anterior</button>
				</form>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php
}

// "Conectar à Demairan": registra o consentimento e leva o administrador à Demairan por POST, no navegador (a chave do
// plugin vai no corpo, não no endereço).
add_action(
	'admin_post_demairan_frete_gratis_conectar',
	function () {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'demairan_frete_gratis_conectar' ) ) {
			wp_die( 'Sem permissão.' );
		}
		$site = demairan_frete_gratis_site();
		if ( ! $site ) {
			wp_die( 'A loja precisa de HTTPS para usar a Demairan.' );
		}
		update_option( DEMAIRAN_FRETE_GRATIS_OPCAO_CONSENTIU, time(), false );
		delete_transient( DEMAIRAN_FRETE_GRATIS_TRANSIENT );
		?>
		<!DOCTYPE html>
		<html lang="pt-BR"><head><meta charset="utf-8"><title>Conectando à Demairan…</title></head>
		<body>
			<form id="demairan-conectar" method="post" action="<?php echo esc_url( DEMAIRAN_FRETE_GRATIS_API . '/woocommerce/conectar' ); ?>">
				<input type="hidden" name="site" value="<?php echo esc_attr( $site ); ?>" />
				<input type="hidden" name="nome" value="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" />
				<input type="hidden" name="segredo" value="<?php echo esc_attr( demairan_frete_gratis_segredo() ); ?>" />
				<input type="hidden" name="app" value="<?php echo esc_attr( DEMAIRAN_FRETE_GRATIS_APP ); ?>" />
				<input type="hidden" name="origem" value="woocommerce-plugin" />
				<p>Conectando à Demairan…</p>
				<noscript><button type="submit">Continuar</button></noscript>
			</form>
			<script>document.getElementById('demairan-conectar').submit();</script>
		</body></html>
		<?php
		exit;
	}
);

// "Abrir o painel": assina na hora do clique (a assinatura vale 5 minutos) e leva à tela da barra no painel.
add_action(
	'admin_post_demairan_frete_gratis_painel',
	function () {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'demairan_frete_gratis_painel' ) ) {
			wp_die( 'Sem permissão.' );
		}
		$assinatura = demairan_frete_gratis_assinatura();
		if ( ! $assinatura ) {
			wp_die( 'A loja precisa de HTTPS para usar a Demairan.' );
		}
		wp_redirect( add_query_arg( $assinatura, DEMAIRAN_FRETE_GRATIS_API . '/woocommerce/entrar' ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}
);

add_action(
	'admin_post_demairan_frete_gratis_desconectar',
	function () {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'demairan_frete_gratis_desconectar' ) ) {
			wp_die( 'Sem permissão.' );
		}
		$ok = demairan_frete_gratis_desconectar();
		wp_safe_redirect( admin_url( 'admin.php?page=demairan-frete-gratis&' . ( $ok ? 'desconectado=1' : 'falha_desconectar=1' ) ) );
		exit;
	}
);

/**
 * Avisa a Demairan (cancela só a Barra de frete grátis; o Avise-me, se houver, continua) e apaga as chaves da REST API
 * que a conexão deste plugin criou. As chaves do Avise-me ficam.
 *
 * Se a Demairan não recebe o aviso (erro de rede ou dela), nada local é apagado e a função devolve false: o lojista
 * tenta de novo com a mesma assinatura.
 *
 * @return bool
 */
function demairan_frete_gratis_desconectar() {
	$assinatura = demairan_frete_gratis_consentiu() ? demairan_frete_gratis_assinatura() : null;
	if ( $assinatura ) {
		$resposta = wp_remote_post( add_query_arg( $assinatura, DEMAIRAN_FRETE_GRATIS_API . '/woocommerce/desconectar' ), array( 'timeout' => 10 ) );
		// 2xx: cancelado. 401: a Demairan não reconhece mais a assinatura (a loja já saiu), então não há o que cancelar.
		// Qualquer outra resposta (erro de rede, 403/429 de intermediário, 5xx) mantém tudo para tentar de novo.
		$codigo = is_wp_error( $resposta ) ? 0 : (int) wp_remote_retrieve_response_code( $resposta );
		if ( ! ( ( $codigo >= 200 && $codigo < 300 ) || 401 === $codigo ) ) {
			return false;
		}
	}
	global $wpdb;
	// A autorização do WooCommerce dá às chaves a descrição "Demairan Barra de frete grátis - API (data)".
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}woocommerce_api_keys WHERE description LIKE %s", $wpdb->esc_like( 'Demairan Barra de frete grátis' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	delete_option( DEMAIRAN_FRETE_GRATIS_OPCAO_LOJA );
	delete_option( DEMAIRAN_FRETE_GRATIS_OPCAO_CONSENTIU );
	delete_transient( DEMAIRAN_FRETE_GRATIS_TRANSIENT );
	return true;
}
