<?php
namespace financialYear;

/**
 * Ce que le logiciel sait lire tout seul dans une pièce déposée.
 *
 * Un avis d'appel de la MSA porte, en toutes lettres, le montant que la clôture demande de saisir.
 * Le lire évite de le recopier, et surtout de se tromper en le recopiant. Le document est un PDF
 * natif, pas un scan : l'extraction de texte suffit, sans OCR ni service extérieur.
 *
 * Ce Lib ne décide de rien. Il rend un montant ou NULL, et l'appelant reste libre de ne pas s'en
 * servir. **Toute défaillance rend NULL** — ghostscript absent, PDF illisible, mise en page
 * inconnue : le produit continue de fonctionner comme si la lecture n'existait pas, et l'utilisateur
 * saisit son montant à la main. C'est la seule posture tenable pour une lecture qui porte sur des
 * documents que personne ne contrôle.
 *
 * Ce qui a été mesuré, le 2026-08-24, sur les six pièces MSA d'un dossier comptable réel :
 * - quatre sont des « Bordereau d'appel de cotisations des non salariés de l'année », et les quatre
 *   portent la ligne cherchée, au même endroit, dans les mêmes termes ;
 * - deux sont des « Notification d'Appel Fractionné », qui portent « MONTANT DE VOTRE APPEL
 *   FRACTIONNE » — un acompte, pas le total annuel. Une recherche naïve de « montant » y lirait
 *   1 782,91 € au lieu de 2 239,00 €, et l'écart annoncé serait entièrement faux.
 *
 * D'où la règle : on ne cherche que la phrase du bordereau annuel, qui n'existe pas dans l'appel
 * fractionné. Un document qui ne la porte pas ne donne rien.
 */
class StatementReaderLib {

	/**
	 * La phrase qui précède le montant sur un bordereau d'appel annuel.
	 *
	 * Volontairement tronquée avant l'année, qui change, et avant l'apostrophe, dont la forme dépend
	 * de la police du document.
	 */
	const SOCIAL_MARKER = 'Montant total de vos cotisations de l';

	/** Au-delà, on ne lit pas : un PDF de dix mégaoctets n'est pas un avis de cotisations. */
	const MAX_SIZE = 4 * 1024 * 1024;

	/**
	 * Secondes de calcul accordées à ghostscript. La lecture se fait pendant la requête qui dépose
	 * l'avis : au-delà, c'est un worker du serveur web qui attend, pour une pièce que gs lit en une
	 * fraction de seconde.
	 */
	const TEXT_TIMEOUT = 10;

	/** Texte lu au plus : bien au-delà de ce que porte un avis de cotisations. */
	const TEXT_LENGTH = 1024 * 1024;

	/**
	 * Le montant des cotisations appelées, lu sur l'avis, ou NULL.
	 */
	public static function readSocialAmount(string $content): ?float {

		$text = self::extractText($content);

		if($text === NULL) {
			return NULL;
		}

		return self::findAmountAfter($text, self::SOCIAL_MARKER);

	}

	/**
	 * Le texte d'un PDF, par ghostscript.
	 *
	 * `-dSAFER` explicite bien qu'il soit le défaut depuis la version 9.50 : le fichier vient de
	 * l'extérieur, et rien ne garantit la version installée sur le serveur qui exécutera ce code.
	 *
	 * Le fichier temporaire est retiré dans tous les cas, y compris quand la commande échoue.
	 */
	public static function extractText(string $content): ?string {

		if($content === '' or strlen($content) > self::MAX_SIZE) {
			return NULL;
		}

		// Un PDF commence par %PDF. Le vérifier évite de lancer un processus sur une image ou un
		// tableur qu'un utilisateur aurait déposé à la place.
		if(str_starts_with($content, '%PDF') === FALSE) {
			return NULL;
		}

		$file = tempnam(sys_get_temp_dir(), 'statement');

		if($file === FALSE) {
			return NULL;
		}

		file_put_contents($file, $content);

		try {
			$output = \media\GhostscriptLib::run(['-q', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-sDEVICE=txtwrite', '-sOutputFile=-', $file], self::TEXT_TIMEOUT, self::TEXT_LENGTH);
		} finally {
			unlink($file);
		}

		return self::getText($output);

	}

	/**
	 * Le texte que rend `GhostscriptLib::run()`, ou NULL quand la lecture n'est pas allée à son terme.
	 *
	 * Un texte coupé à sa borne, ou par un arrêt de gs (`code` à -1), rend NULL comme une lecture qui
	 * échoue : la phrase cherchée pourrait être dans ce qui manque. Un autre code reste lu, comme avant
	 * le passage par le helper : gs rend 0 sur un PDF qu'il a dû réparer comme sur un fichier qui n'en
	 * est pas un.
	 */
	public static function getText(?array $output): ?string {

		if($output === NULL or $output['cut'] or $output['code'] === -1) {
			return NULL;
		}

		return (trim($output['output']) !== '') ? $output['output'] : NULL;

	}

	/**
	 * Le premier montant qui suit une phrase, sur la même ligne.
	 *
	 * Le format est celui du document : des groupes de trois chiffres séparés par une espace, une
	 * virgule décimale, deux décimales. L'exigence des décimales est ce qui empêche de prendre
	 * l'année qui suit la phrase — « de l'année 2024 » précède le montant sur la même ligne.
	 *
	 * Les apostrophes sont normalisées avant la recherche : le texte extrait porte celle de la
	 * police du document, et une phrase écrite avec l'autre ne se retrouverait pas.
	 */
	public static function findAmountAfter(string $text, string $marker): ?float {

		$text = str_replace(['’', '‘'], "'", $text);

		foreach(preg_split('/\R/', $text) as $line) {

			if(str_contains($line, $marker) === FALSE) {
				continue;
			}

			if(preg_match('/(\d{1,3}(?: \d{3})*),(\d{2})/', $line, $match) === 1) {
				return (float)(str_replace(' ', '', $match[1]).'.'.$match[2]);
			}

		}

		return NULL;

	}

}
?>
