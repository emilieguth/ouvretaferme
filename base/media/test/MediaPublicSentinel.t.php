<?php
namespace media;

/**
 * Quels fichiers media.ouvretaferme.org sert-il à qui en tient l'adresse ?
 *
 * **De quoi c'est l'inventaire.** Les types de `MediaSetting::$types`, chacun rangé public ou privé.
 * Un type public est une image qu'une page publique montre (boutique, site, vignette) ou qu'un
 * courriel embarque : son adresse se donne, et Nginx la sert sans session. Un type privé est un
 * document d'une structure (justificatif, relevé, facture, bilan, pièce jointe) : il se lit par la
 * route de son paquet, qui vérifie les droits, jamais par son adresse sur le stockage.
 *
 * **Pourquoi une sentinelle.** Le hash est imprévisible, mais une adresse qui le porte ouvre le fichier
 * à quiconque la reçoit, sans jeton ni session : une copie de base, un journal, un courriel transféré
 * suffisent. Le vhost `media` de `prod.cfg` et `dev.cfg` ne sert donc que les dossiers des types publics,
 * et un type ajouté à `MediaSetting::$types` sans y être rangé serait refusé par Nginx sans que rien ne
 * le dise, ou servi à tous si on l'ajoutait au vhost sans y penser.
 *
 * **Où un type se range.** Un type de base/media se range dans `PUBLIC` ou `PRIVATE`, et dans `ROUTED` aussi s'il
 * est servi par une route. Un type qu'un package déclare (`MediaLib::getObserverTypes()`) se range dans sa
 * déclaration, sous `sentinel` et la clé `media`, que la sentinelle lit sans nommer le package
 * (`MediaLib::getSentinelDeclarations()`) : une copie qui retire le package retire avec lui la description de ses
 * types.
 *
 * Elle vérifie, dans les deux sens à chaque fois :
 * 1. chaque type est rangé public ou privé, ici ou par son package, et chaque entrée désigne un type ;
 * 2. la liste du `location` du vhost `media` est exactement celle des types publics, en production comme en dev ;
 * 3. aucun fichier PHP ne demande l'adresse d'un type privé (`getUrlByHash()`, `getUrlByElement()`), hormis les types
 *    routés, dont l'adresse est celle de la route qui les sert, et jamais celle du stockage (point 4) ;
 * 4. l'adresse d'un type routé ne commence jamais par celle du vhost media.
 *
 * La déclaration fait foi sur le vhost : un écart au point 2 se corrige dans le `.cfg`, et un écart au
 * point 1 se range ici ou dans la déclaration du package, avec sa raison, avant d'ajouter le dossier au `.cfg`.
 *
 * Lecture seule, rien n'est écrit en base.
 *
 * Lancement : dev/test package=media file=MediaPublicSentinel
 */
class MediaPublicSentinelTest extends \Test {

	const PUBLIC = [
		'user-vignette' => 'la photo d\'un utilisateur, montrée à ses interlocuteurs et rendue par l\'API',
		'shop-logo' => 'le logo d\'une boutique en ligne publique',
		'shop-banner' => 'la bannière d\'une boutique en ligne publique',
		'amap-producer-photo' => 'la photo d\'un producteur sur la page publique de l\'AMAP',
		'editor' => 'les images d\'un texte riche, que les sites et les boutiques publient, et celles des messages des salons d\'annonces de la communauté, dont les photos restent publiques',
		'plant-vignette' => 'la vignette d\'une culture, commune à la bibliothèque',
		'product-vignette' => 'la photo d\'un produit en boutique',
		'learning-course' => 'la vignette d\'une formation du catalogue',
		'learning-quiz' => 'l\'image d\'une question de quiz',
		'block-item' => 'l\'image d\'une étape, d\'un volet, d\'un onglet ou d\'un chiffre, montrée avec le contenu qui la porte',
		// Les trois suivants sont des photos que seuls les membres voient. Elles restent servies tant
		// qu'aucune route authentifiée ne les remplace : leurs écrans les montrent par leur adresse.
		'maintenance-done' => 'les photos d\'un entretien de matériel, montrées par leur adresse',
		'tool-vignette' => 'la vignette d\'un outil, montrée par son adresse',
		'gallery' => 'les photos de la galerie d\'une structure, montrées par leur adresse',
		'structure-email-banner' => 'la bannière des courriels d\'une structure, que le client lit dans sa messagerie',
		'structure-banner' => 'la bannière d\'une structure sur ses pages publiques',
		'structure-logo' => 'le logo d\'une structure, sur ses pages publiques, ses courriels et ses PDF',
		'website-favicon' => 'l\'icône d\'un site public',
		'website-logo' => 'le logo d\'un site public',
		'website-banner' => 'la bannière d\'un site public',
		'webpage-banner' => 'la bannière d\'une page de site public',
	];

	const PRIVATE = [
		'amap-charter' => 'la charte d\'une AMAP, téléchargée par la page de configuration',
		'pdf-content' => 'les PDF de ventes et de factures, lus par le paquet selling',
		'invoicing-event' => 'les pièces jointes d\'une facture électronique reçue',
		'invoicing-pdf' => 'le PDF d\'une facture électronique',
		'financial-year-pdf' => 'les états financiers d\'un exercice, lus par l\'écran ou par la route financialYear/{id}/document de l\'API',
		'learning-attachment' => 'les pièces jointes d\'une leçon, servies par la route qui vérifie l\'inscription',
		'learning-date-sheet' => 'la feuille d\'émargement d\'une session de formation',
		'learning-date-certificate' => 'les certificats de réalisation VIVEA d\'une date de formation, servis par la route formation/date/certificat/{id} à qui écrit la formation',
		'external-file' => 'les fichiers importés d\'une vente externe',
		'proof-file' => 'les justificatifs comptables',
		'bank-statement' => 'les relevés bancaires importés',
		'user-avatar-upload' => 'le modèle 3D téléversé par un utilisateur, servi par la route user/avatar/modele/{id} à son auteur et aux membres d\'une structure commune qui le montre dans ses scènes',
		'map-decor-upload' => 'le modèle 3D téléversé à la place d\'un bâtiment, servi par la route map/decorUpload:model à ceux qui gèrent la structure',
		'loan-document' => 'le tableau d\'amortissement ou le contrat d\'un emprunt',
	];

	/**
	 * Les types privés dont l'Ui rend l'adresse de la route qui les sert, et non celle du stockage : leur adresse se
	 * demande comme celle d'un type public, et le point 4 vérifie qu'elle ne mène jamais au vhost media.
	 */
	const ROUTED = [];

	const VHOSTS = [
		'main/main/conf/rewrite/prod.cfg' => 'media.ouvretaferme.org',
		'main/main/conf/rewrite/dev.cfg' => 'media.dev-ouvretaferme.org',
		'internal/yesterday/conf/rewrite/yesterday.cfg' => 'media.hiersurouvretaferme.org',
	];

	/**
	 * Les types qu'un package déclare lui-même sous cette valeur (`PUBLIC`, `PRIVATE` ou `ROUTED`), avec leur raison, que
	 * cette sentinelle ne nomme pas. Une valeur inconnue ne range le type nulle part, et `testPackageDeclarations()` la
	 * refuse.
	 *
	 * @return array<string, string>
	 */
	private static function getDeclared(string $value): array {

		$declared = [];

		foreach(MediaLib::getSentinelDeclarations('media') as $type => $declaration) {

			if(is_array($declaration) and ($declaration[0] ?? NULL) === $value) {
				$declared[$type] = $declaration[1] ?? '';
			}

		}

		return $declared;

	}

	/**
	 * Les types publics : ceux de `PUBLIC`, puis ceux qu'un package déclare `PUBLIC`. Le dossier de chacun entre dans
	 * le vhost à la main, et `testVhostServesOnlyPublicTypes()` le vérifie.
	 */
	private static function getPublic(): array {
		return self::PUBLIC + self::getDeclared('PUBLIC');
	}

	/**
	 * Les types privés : ceux de `PRIVATE`, puis ceux qu'un package déclare `PRIVATE` ou `ROUTED`, un type routé étant
	 * privé.
	 */
	private static function getPrivate(): array {
		return self::PRIVATE + self::getDeclared('PRIVATE') + self::getDeclared('ROUTED');
	}

	/**
	 * Les types routés : ceux de `ROUTED`, puis ceux qu'un package déclare `ROUTED`.
	 */
	private static function getRouted(): array {
		return self::ROUTED + self::getDeclared('ROUTED');
	}

	/**
	 * Ce qu'un package déclare tient seul : `PUBLIC`, `PRIVATE` ou `ROUTED`, avec sa raison, sur un type qu'aucune liste
	 * de la sentinelle ni aucun autre package ne range déjà, et dont `MediaSetting::$types` garde la déclaration du
	 * package (un type de base/media du même nom l'emporterait sur lui, `+=` gardant le premier).
	 */
	public function testPackageDeclarations(): void {

		$seen = [];
		$wrong = [];

		foreach(MediaLib::getObserverTypesByPackage() as $package => $types) {

			foreach($types as $type => $setting) {

				if(isset($seen[$type])) {
					$wrong[] = $type.' (déclaré par '.$seen[$type].' et par '.$package.')';
				}

				$seen[$type] = $package;

				if(isset($setting['sentinel']) === FALSE) {
					continue;
				}

				$declaration = $setting['sentinel']['media'] ?? NULL;

				if($declaration === NULL) {
					$wrong[] = $type.' (déclaration de '.$package.' sans clé media)';
					continue;
				}

				if(
					is_array($declaration) === FALSE or
					count($declaration) !== 2 or
					in_array($declaration[0] ?? NULL, ['PUBLIC', 'PRIVATE', 'ROUTED'], TRUE) === FALSE or
					is_string($declaration[1]) === FALSE or
					trim($declaration[1]) === ''
				) {
					$wrong[] = $type.' (déclaré par '.$package.' autrement que [\'PUBLIC\', \'PRIVATE\' ou \'ROUTED\', raison])';
				}

				if(isset(self::PUBLIC[$type]) or isset(self::PRIVATE[$type]) or isset(self::ROUTED[$type])) {
					$wrong[] = $type.' (déclaré par '.$package.' et rangé dans MediaPublicSentinelTest)';
				}

				if((MediaSetting::$types[$type] ?? NULL) !== $setting) {
					$wrong[] = $type.' (déclaré par '.$package.', mais MediaSetting::$types en porte une autre définition)';
				}

			}

		}

		$this->assertEquals([], $wrong, 'déclaration de type de média par un package refusée : '.implode(' · ', $wrong));

	}

	public function testEveryTypeIsClassified(): void {

		$types = array_keys(MediaSetting::$types);
		$declared = array_merge(array_keys(self::getPublic()), array_keys(self::getPrivate()));

		$both = array_values(array_intersect(array_keys(self::getPublic()), array_keys(self::getPrivate())));
		$this->assertEquals([], $both, 'type déclaré à la fois public et privé : '.implode(', ', $both));

		$undeclared = array_values(array_diff($types, $declared));
		$this->assertEquals([], $undeclared, 'type de MediaSetting::$types rangé ni dans PUBLIC ni dans PRIVATE de MediaPublicSentinelTest, ni par la déclaration de son package : '.implode(', ', $undeclared).'. Le ranger avec sa raison, puis, s\'il est public, ajouter son dossier au location du vhost media de prod.cfg et dev.cfg');

		$stale = array_values(array_diff($declared, $types));
		$this->assertEquals([], $stale, 'entrée de MediaPublicSentinelTest qui ne désigne plus aucun type de MediaSetting::$types, à retirer : '.implode(', ', $stale));

	}

	public function testVhostServesOnlyPublicTypes(): void {

		foreach(self::VHOSTS as $file => $serverName) {

			// Retiré de la copie publiée, un vhost n'y sert rien : sa déclaration vaut dans le dépôt de l'équipe, d'où la copie se refait
			if(\dev\SentinelLib::isRemovedByExport($file)) {
				continue;
			}

			$served = self::getServedDirectories($file, $serverName);

			$this->assertTrue($served !== NULL, 'location des dossiers servis introuvable dans le server '.$serverName.' de '.$file);

			$missing = array_values(array_diff(array_keys(self::getPublic()), $served ?? []));
			$this->assertEquals([], $missing, 'type public que le vhost '.$serverName.' de '.$file.' ne sert pas, à ajouter au .cfg : '.implode(', ', $missing));

			$extra = array_values(array_diff($served ?? [], array_keys(self::getPublic())));
			$this->assertEquals([], $extra, 'dossier servi par le vhost '.$serverName.' de '.$file.' sans être déclaré public : '.implode(', ', $extra).'. La déclaration fait foi : retirer le dossier du .cfg, ou ranger le type public si l\'adresse doit se donner à tous');

		}

	}

	public function testNoUrlForPrivateType(): void {

		$classes = [];

		$types = array_diff(array_keys(self::getPrivate()), array_keys(self::getRouted()));

		// Une classe se nomme entière, ou sans son espace de noms dans le fichier qui l'ouvre
		foreach($types as $type) {

			$class = MediaSetting::getClass($type).'Ui';
			$namespace = substr($class, 0, strrpos($class, '\\'));

			$classes[] = '(?:'.preg_quote($namespace, '/').'\\\\)?'.preg_quote(substr($class, strlen($namespace) + 1), '/');

		}

		$pattern = '/(?:new\s+\\\\?(?:'.implode('|', $classes).')\(\)|MediaUi::getInstance\(\s*\'(?:'.implode('|', array_map(fn($type) => preg_quote($type, '/'), $types)).')\'\s*\))\s*->\s*getUrlBy(?:Hash|Element)\(/';

		$found = [];

		foreach(\dev\SentinelLib::getFiles('.php') as $file) {

			$content = file_get_contents($file);

			if(preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE) > 0) {
				foreach($matches[0] as [$match, $offset]) {
					$found[] = substr($file, strlen(\dev\SentinelLib::getRoot()) + 1).':'.(substr_count($content, "\n", 0, $offset) + 1);
				}
			}

		}

		$this->assertEquals([], $found, 'adresse sur media.ouvretaferme.org demandée pour un type privé, que Nginx refuse : '.implode(' · ', $found).'. Le fichier se lit sur le disque par getBasenameByHash() et se rend par une route qui vérifie les droits');

	}

	public function testRoutedUrlNeverStorage(): void {

		$hash = str_repeat('a', 19).'j';

		foreach(array_keys(self::getRouted()) as $type) {

			$this->assertTrue(isset(self::getPrivate()[$type]), 'type routé absent des types privés de MediaPublicSentinelTest : '.$type.'. Un type servi par une route est privé');

			$uiMedia = MediaUi::getInstance($type);

			$sizes = array_merge([NULL], array_keys(MediaSetting::$types[$type]['imageFormat'] ?? []));

			foreach($sizes as $size) {

				foreach([NULL, 123] as $version) {

					$url = $uiMedia->getUrlByHash($hash, $size, $version);

					$this->assertTrue($url !== NULL, 'adresse absente pour le type routé '.$type.' au format '.($size ?? 'original'));
					$this->assertFalse(str_starts_with((string)$url, MediaSetting::getUrl()), 'adresse sur le vhost media rendue pour le type routé '.$type.' au format '.($size ?? 'original').' : '.$url.'. Son Ui doit rendre l\'adresse de la route qui vérifie le droit');
					$this->assertTrue(str_contains((string)$url, $hash), 'adresse du type routé '.$type.' sans son hash : '.$url);

				}

			}

			// Un format inconnu ne retombe pas sur l'original
			$this->assertEquals(NULL, $uiMedia->getUrlByHash($hash, 'unknown'), 'adresse rendue pour un format inconnu du type routé '.$type);

			// Le type n'écrit dans aucun champ : l'adresse par l'élément n'existe pas
			if(MediaSetting::$types[$type]['field'] === NULL) {

				$thrown = FALSE;

				try {
					$uiMedia->getUrlByElement(new \AnonymousElement(['id' => 1]));
				} catch(\Exception) {
					$thrown = TRUE;
				}

				$this->assertTrue($thrown, 'adresse par l\'élément rendue pour le type routé '.$type.', qui n\'écrit dans aucun champ');

			}

		}

	}

	/** Les dossiers du `location ~ ^/(?:…)/` du server qui porte ce nom, ou NULL s'il n'y en a pas. */
	private static function getServedDirectories(string $file, string $serverName): ?array {

		$content = file_get_contents(\dev\SentinelLib::getRoot().'/'.$file);

		foreach(preg_split('/^server\s*\{/m', $content) as $block) {

			if(
				preg_match('/server_name\s+'.preg_quote($serverName, '/').'\s*;/', $block) !== 1 or
				preg_match('/location\s+~\s+\^\/\(\?:([a-z0-9|-]+)\)\/\s*\{/', $block, $match) !== 1
			) {
				continue;
			}

			return explode('|', $match[1]);

		}

		return NULL;

	}

}
?>
