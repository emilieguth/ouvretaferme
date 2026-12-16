<?php
/**
 * La page de passage d'une ancienne adresse de la documentation dont une ancre mène à une autre leçon
 * que la page (`main/main/page/doc.p.php`). Elle lit l'ancre dans le navigateur, la seule à la connaître,
 * et remplace l'adresse par la leçon, l'ancre gardée pour les leçons qui portent la même. Sans script,
 * elle mène à la leçon de la page au bout d'une seconde. Elle ne s'indexe pas.
 */
new HtmlView('anchors', function($data, HtmlTemplate $t) {

	$url = encode($data->url);
	$refresh = '1; url='.$url;
	$json = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES;

	echo '<!DOCTYPE html>';
	echo '<html lang="fr">';
		echo '<head>';
			echo '<meta charset="utf-8"/>';
			echo '<meta name="robots" content="noindex"/>';
			echo '<meta http-equiv="refresh" content="'.$refresh.'"/>';
			echo '<title>'.s("Aide de {siteName}").'</title>';
		echo '</head>';
		echo '<body>';
			echo '<p><a href="'.$url.'">'.s("Lire l'aide").'</a></p>';
			echo '<script>';
				echo 'const anchors = '.json_encode($data->anchors, $json).';';
				echo 'const anchor = location.hash.substring(1);';
				echo 'location.replace((Object.hasOwn(anchors, anchor) ? anchors[anchor] : '.json_encode($data->url, $json).') + location.hash);';
			echo '</script>';
		echo '</body>';
	echo '</html>';

});
?>
