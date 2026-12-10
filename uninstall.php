<?php
/**
 * Desinstalação: desconecta a Barra de frete grátis da Demairan (cancela só este app) e apaga o que o plugin guardou.
 * Desativar sem desinstalar só tira a barra da vitrine; o app continua instalado até ser desinstalado ou desconectado.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/demairan-frete-gratis.php';

// Se a Demairan não recebeu o aviso, o segredo e a conexão ficam no banco: reinstalar o plugin permite desconectar de novo.
if ( demairan_frete_gratis_desconectar() ) {
	delete_option( DEMAIRAN_FRETE_GRATIS_OPCAO_SEGREDO );
}
