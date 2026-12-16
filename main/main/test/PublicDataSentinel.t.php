<?php
namespace main;

/**
 * Test-sentinelle : le code publié ne porte aucune donnée réelle (chantier open-source, lot 2).
 *
 * Le dépôt public est un export du dépôt de l'équipe, privé des chemins de
 * `MainSetting::EXPORT_PRIVATE_PATHS`. Tout le reste part tel quel, historique d'export compris : un
 * SIRET, une adresse ou un identifiant de structure écrit dans un test ou un commentaire est publié le
 * jour où il est commité, et ne se retire plus. Ce test lit tout ce qui sera publié, et refuse quatre formes de
 * donnée réelle :
 *
 * - un nombre de 9 ou 14 chiffres dont la clé de Luhn est juste, c'est-à-dire un SIREN ou un SIRET
 *   possible, sauf la série fictive `0000000…`, les nombres déclarés dans FICTIVE_NUMBERS et le bloc
 *   d'un registre public déclaré dans PUBLIC_REGISTRIES ;
 * - une adresse électronique hors des domaines réservés aux exemples (`example.org`, `exemple.fr`,
 *   `….example`) et de `ouvretaferme.org`, sauf les fichiers déclarés dans EMAIL_FILES, pour le seul
 *   domaine d'EMAIL_FILE_DOMAINS quand ils y figurent ;
 * - `structure=<n>` ou `structure_<n>` qui ne désigne ni une structure du décor
 *   (`StructureSetting::FIXTURE_STRUCTURES`) ni un identifiant déclaré dans STRUCTURE_IDS ;
 * - un IBAN français dont la clé modulo 97 est juste, c'est-à-dire un compte possible, sauf ceux
 *   déclarés dans FICTIVE_IBANS.
 *
 * Chaque déclaration est aussi confrontée au code : une valeur déclarée que plus aucun fichier ne
 * porte, ou un chemin privé qui ne désigne plus aucun fichier, échoue et demande le retrait de la
 * déclaration. Ce fichier ne compte pas parmi ceux qui portent une valeur : il les écrit toutes en les
 * déclarant. C'est le code qui fait foi.
 *
 * Elle refuse aussi le prénom ou le nom d'un auteur de commit du dépôt, que l'équipe écrit en citant
 * une décision : « décidé le 2026-10-16 » se suffit. Les noms se lisent dans `git log`, pour que ce
 * fichier publié n'en écrive aucun.
 *
 * Elle refuse enfin le numéro d'une structure ou d'un compte écrit en prose, dans un commentaire, un
 * libellé ou un message, sous la forme que décrit testNoStructureIdInProse().
 *
 * Ce que la lecture ne voit pas, et qui reste à la charge de la relecture : un nom de personne hors
 * des auteurs, un nom de structure réelle, un SIREN écrit avec des espaces ou collé à une lettre ou à
 * un tiret bas (en tête d'un nom de fichier FEC, dans un numéro de TVA, dans une adresse électronique
 * de facturation), un identifiant de créancier SEPA, un identifiant de structure passé autrement
 * qu'en `structure=` ou `structure_` ou qu'en prose derrière l'un des mots de STRUCTURE_PROSE,
 * un numéro de téléphone, un IBAN étranger, les images et
 * les binaires (les extensions de BINARY et tout fichier qui porte un octet nul, dont une capture
 * d'écran peut montrer un numéro réel), et la forme dérivée de `.claude/` que publiera le kit.
 *
 * Lancement : dev/test package=main file=PublicDataSentinel
 */
class PublicDataSentinelTest extends \Test {

	/**
	 * Dépendances tierces, qui gardent leurs propres mentions, et fichiers que git suit sans qu'ils
	 * soient du code de Ouvretaferme.
	 */
	const THIRD_PARTY = ['/vendor/', '/node_modules/', '/static/lib/'];

	/**
	 * Formats compressés, dont le flux peut contenir n'importe quelle suite de caractères sans
	 * qu'aucun octet nul ne la trahisse au début du fichier.
	 */
	const BINARY = ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'ico', 'woff', 'woff2', 'ttf', 'otf', 'eot', 'zip', 'gz', 'mp4', 'webm', 'mp3'];

	/**
	 * Nombres à clé de Luhn juste qui ne désignent aucune entreprise réelle autre que l'éditeur.
	 */
	const FICTIVE_NUMBERS = [
		'134217728' => 'une taille en octets, 2 puissance 27',
		'999999998' => 'un identifiant de verrou fabriqué par le test',
		'643717713' => 'une constante de l\'algorithme MD5',
		'102075736' => 'SIREN de la SAS OTF, éditeur, publié dans les CGU',
		'10207573600011' => 'SIRET de la SAS OTF, éditeur, publié dans les CGU',
		// Les intercommunalités que geo.api.gouv.fr rend pour les lieux du décor et des tests du lieu de
		// production : des collectivités, publiées au répertoire national des EPCI, jamais une personne.
		'200067825' => 'SIREN de la communauté d\'agglomération Gap-Tallard-Durance',
		'200069177' => 'SIREN de la communauté de communes Mond\'Arverne Communauté',
		'241501055' => 'SIREN de la communauté de communes Sumène-Artense',
		'242010056' => 'SIREN de la communauté d\'agglomération du Pays Ajaccien',
		'200054781' => 'SIREN de la Métropole du Grand Paris',
		'356000000' => 'SIREN de La Poste, dont les établissements font exception à la clé de Luhn : le contrôle du SIRET le nomme pour appliquer la règle de l\'INSEE',
		'35600000000048' => 'SIRET du siège de La Poste, le seul de ses établissements à clé de Luhn juste, que le test de cette exception éprouve',
		'123456782' => 'suite croissante à clé juste, exemple de la règle BR-FR-MAP-01 de la facturation électronique, recopiée mot pour mot',
	];

	/**
	 * IBAN français à clé juste qui ne désignent aucun compte, sans leurs espaces.
	 */
	const FICTIVE_IBANS = [
		'FR7630006000011234567890189' => 'l\'exemple des documentations bancaires, au numéro de compte en suite croissante',
		'FR7630004000031234567890143' => 'un compte fabriqué en suite croissante, dont la lecture d\'un relevé éprouve la clé juste',
		'FR7610107001011234567890129' => 'un second compte fabriqué en suite croissante, pour le relevé d\'une autre banque',
		'FR7699999000010000000000115' => 'le RIB du décor des fichiers OFX, d\'une banque 99999 qu\'aucun établissement ne porte',
		'FR9630004008230001234567A40' => 'un compte fabriqué en suite croissante terminé par une lettre, dont l\'IBAN éprouve la clé RIB',
	];

	/**
	 * Fichiers qui recopient un registre public d'organismes, par exemple une liste de collectivités
	 * publiée par l'État, et la raison pour laquelle ses numéros ne désignent ni une personne ni une
	 * structure. Seules les lignes entre REGISTRY_START et REGISTRY_END sont tolérées : un SIREN écrit
	 * ailleurs dans le même fichier reste refusé.
	 */
	const PUBLIC_REGISTRIES = [
	];

	const REGISTRY_START = '// Début du registre public';
	const REGISTRY_END = '// Fin du registre public';

	/**
	 * Fichiers dont les adresses ne désignent personne.
	 */
	const EMAIL_FILES = [
		'base/user/test/AdminLog.t.php' => 'une adresse de placeholder',
		'base/user/test/LoginAttempt.t.php' => 'une adresse de placeholder, éprouvée en casse mêlée',
		'framework/dev/test/Filter.t.php' => 'des adresses fabriquées pour éprouver la syntaxe',
		'framework/util/lib/CrawlerDetect.php' => 'l\'auteur de la bibliothèque tierce, sous licence MIT',
		'framework/util/lib/Fixtures/AbstractProvider.php' => 'l\'auteur de la bibliothèque tierce, sous licence MIT',
		'framework/util/lib/Fixtures/Crawlers.php' => 'l\'auteur de la bibliothèque tierce, sous licence MIT',
		'framework/util/lib/Fixtures/Exclusions.php' => 'l\'auteur de la bibliothèque tierce, sous licence MIT',
		'framework/util/lib/Fixtures/Headers.php' => 'l\'auteur de la bibliothèque tierce, sous licence MIT',
	];

	/**
	 * Fichiers d'EMAIL_FILES dont la déclaration ne vaut que pour un domaine : toute adresse d'un autre
	 * domaine y reste refusée. Le domaine est celui d'un service, pas d'une personne, et le code éprouvé
	 * l'écrit en clair pour recomposer l'adresse.
	 */
	const EMAIL_FILE_DOMAINS = [];

	/**
	 * Identifiants de structure écrits hors du décor.
	 */
	const STRUCTURE_IDS = [
		1 => 'la base de structure de la démo et celle du bac à sable, demo_structure_1 et sandbox_structure_1',
		2 => 'la base du bac à sable d\'une seconde structure, sandbox_structure_2, dont un test calcule le nom sans l\'ouvrir',
		7 => 'la structure de référence des tests, sans donnée attachée hors base',
		0 => 'aucune structure : la valeur du filtre « tous les producteurs » d\'une boutique collective',
	];

	/**
	 * Lignes qui nomment un auteur du dépôt, par fichier : le compte ne peut que baisser. Reste la
	 * constante marquée de l'attestation du FEC, que l'export vide dans la copie publique.
	 */
	const AUTHOR_NAME_LINES = [
		'accounting/financialYear/FinancialYear.s.php' => 1,
	];

	/**
	 * Registre des valeurs marquées `#[\ClosedSource]`, `fichier:NOM`, une propriété avec son `$`, sans
	 * aucune valeur. Il se lit dans les deux sens : un marqueur posé sans son entrée échoue, et une entrée
	 * dont le marqueur a disparu aussi, pour qu'un merge qui retire l'attribut ne republie pas la liste
	 * en silence.
	 */
	const CLOSED_SOURCE = [
		'accounting/account/Account.s.php:ANCILLARY_STRUCTURE_BETA_DEV',
		'accounting/account/Account.s.php:ANCILLARY_STRUCTURE_BETA_PROD',
		'accounting/company/Company.s.php:NATURE_STRUCTURE_BETA_PROD',
		'accounting/financialYear/FinancialYear.s.php:ACCRUAL_STRUCTURE_EXCLUDED',
		'accounting/financialYear/FinancialYear.s.php:FEC_ATTESTATION',
		'accounting/financialYear/FinancialYear.s.php:MANAGEMENT_FILE_STRUCTURE_BETA',
		'accounting/financialYear/FinancialYear.s.php:MICRO_ENTREPRISE_STRUCTURE_BETA_DEV',
		'accounting/financialYear/FinancialYear.s.php:REVIEW_USERS',
		'accounting/financialYear/FinancialYear.s.php:TAX_RETURN_STRUCTURE_BETA_DEV',
		'accounting/financialYear/FinancialYear.s.php:TAX_RETURN_STRUCTURE_BETA_PROD',
		'accounting/financialYear/FinancialYear.s.php:TAX_SYSTEM_GENERAL_STRUCTURE_BETA',
		'accounting/financialYear/lib/Rejeu.l.php:SET_ASIDE',
		'accounting/financialYear/lib/Rejeu.l.php:STATE_AMORTIZATIONS',
		'accounting/financialYear/lib/Rejeu.l.php:STATE_OPENINGS',
		'accounting/projection/Projection.s.php:PROJECTION_STRUCTURE_BETA',
		'base/mail/Mail.s.php:NEWSLETTER_STRUCTURE',
		'base/structure/Structure.s.php:API_STRUCTURE_BETA',
		'base/structure/Structure.s.php:API_UNLIMITED_STRUCTURES',
		'base/structure/Structure.s.php:SCHOOL_STRUCTURES',
		'base/user/User.s.php:$apiUserId',
		'base/user/User.s.php:DESIGN_USERS',
		'base/user/User.s.php:INRAE_USERS',
		'base/user/User.s.php:TOS_URL',
		'commercialisation/amap/Amap.s.php:BETA_STRUCTURES',
		'commercialisation/amap/Amap.s.php:BETA_USERS',
		'commercialisation/pass/Pass.s.php:STRUCTURES',
		'commercialisation/quotation/Quotation.s.php:REGIONS_USERS',
		'commercialisation/shop/Shop.s.php:SHARED_CARD_PILOTS_DEV',
		'internal/security/Security.s.php:THRESHOLDS',
		'main/learning/Learning.s.php:ARTICLES',
		'main/learning/Learning.s.php:COURSE_ACCOUNTING',
		'main/learning/Learning.s.php:COURSE_ARTICLES',
		'main/learning/Learning.s.php:STRUCTURE_BETA_PROD',
		'main/learning/Learning.s.php:STRUCTURE_SUBSCRIPTION_DEV',
		'main/learning/Learning.s.php:STRUCTURE_SUBSCRIPTION_PROD',
		'main/learning/Learning.s.php:STRUCTURE_TUTORIAL',
		'main/learning/Learning.s.php:STRUCTURE_ZOOM',
		'main/main/Main.s.php:ANONYMOUS_SERVED_CLOSED',
		'main/main/Main.s.php:SAS_STRUCTURE',
		'main/website/Website.s.php:BLOG_STRUCTURE',
		'main/website/Website.s.php:DOMAINS_RESERVED',
	];

	/**
	 * Valeurs propres à l'exploitant déjà publiées sans marqueur, que le lot suivant marquera, chacune
	 * avec ce qui la retient. La liste ne peut que baisser, et l'export refuse de poser la copie
	 * publique tant qu'elle n'est pas vide. Elle reste déclarée, vide, parce que l'export la lit
	 * (`.claude/open-source/export.py`) et refuse une révision qui ne la déclare pas.
	 */
	const CLOSED_SOURCE_PENDING = [];

	/**
	 * Listes que la lecture reconnaît et qui ne nomment ni structure ni compte de l'exploitant, chacune
	 * avec ce qu'elle porte : elles restent pleines dans la copie publique.
	 */
	const CLOSED_SOURCE_PUBLIC = [
		'base/user/User.s.php:COUNTRY_FRANCE' => 'des pays de la table `Country`, la France et ses territoires',
		'base/user/User.s.php:COUNTRY_BELGIUM' => 'un pays de la table `Country`',
		'framework/api/lib/ClientRequest.l.php:DOMAINS_ADMIN' => 'des domaines de l\'API réservés à l\'équipe, pas des noms de comptes',
	];

	/**
	 * Segments de nom qui désignent une liste de structures ou de comptes dès que sa valeur porte un
	 * identifiant. `ADMIN` ne vaut que pour un tableau de chaînes, des noms de comptes : seul, le mot
	 * nomme aussi une valeur d'énumération.
	 */
	const CLOSED_SOURCE_NAMES = ['STRUCTURE', 'STRUCTURES', 'USER', 'USERS', 'BETA', 'PILOTS'];

	const EMAIL_DOMAIN = '/(^|[.-])(example|exemple)\.[a-z]{2,}$|\.example$|(^|\.)ouvretaferme\.org$/i';

	const STRUCTURE_PROSE = '/\b(structures?|fermes?( école)?|utilisateurs?|user) (?:n°|#|numéro)? ?([0-9]{1,5})\b(?!\s?%)/iu';

	public function testPrivatePathsMatchFiles(): void {

		$stale = [];

		// Une copie publiée n'a, par construction, plus aucun fichier privé : chaque chemin y serait périmé.
		$patterns = \dev\SentinelLib::isExport() ? [] : MainSetting::EXPORT_PRIVATE_PATHS;

		foreach($patterns as $pattern) {

			$matched = FALSE;

			foreach(array_keys($this->requireTracked()) as $file) {
				if(MainSetting::isExportPrivate($file, [$pattern])) {
					$matched = TRUE;
					break;
				}
			}

			if($matched === FALSE) {
				$stale[] = $pattern;
			}

		}

		$this->assertEquals([], $stale, 'chemin privé qui ne désigne plus aucun fichier suivi, le retirer de MainSetting::EXPORT_PRIVATE_PATHS : '.implode(' · ', $stale));

	}

	public function testNoRealCompanyNumber(): void {

		$found = [];
		$used = [];
		$markers = [];
		$registriesFound = [];

		// La déclaration porte chaque nombre en clair : lue comme un fichier qui s'en sert, elle se tiendrait elle-même.
		$own = self::getOwnFile();

		foreach($this->getPublished() as $file => $lines) {

			$scan = self::scanCompanyNumbers($file, self::PUBLIC_REGISTRIES, $lines);

			$found = array_merge($found, $scan['found']);

			if($file !== $own) {
				$used += $scan['used'];
			}
			$markers = array_merge($markers, $scan['markers']);

			if($scan['registry']) {
				$registriesFound[$file] = TRUE;
			}

		}

		$this->assertEquals([], $markers, 'repère de registre public mal posé, chaque bloc ouvre par « '.self::REGISTRY_START.' » et ferme par « '.self::REGISTRY_END.' », seuls sur leur ligne, dans un fichier déclaré dans PUBLIC_REGISTRIES : '.implode(' · ', $markers));
		$this->assertEquals([], $found, 'SIREN ou SIRET possible sur un chemin publié, le remplacer par un numéro de la série fictive 0000000… (clé de Luhn juste), ou le déclarer dans FICTIVE_NUMBERS avec la raison pour laquelle il ne désigne personne : '.implode(' · ', $found));
		$this->assertEquals([], array_keys(array_diff_key(self::FICTIVE_NUMBERS, $used)), 'nombre déclaré dans FICTIVE_NUMBERS que plus aucun fichier publié ne porte, retirer la déclaration');
		$this->assertEquals([], array_keys(array_diff_key(self::PUBLIC_REGISTRIES, $registriesFound)), 'fichier déclaré dans PUBLIC_REGISTRIES qui ne porte plus aucun bloc de registre public, retirer la déclaration');

	}

	/**
	 * Le bloc d'un registre public ne protège que ses propres lignes, et un repère seul ou hors d'un
	 * fichier déclaré se refuse, sans quoi un repère oublié ouvrirait la fin du fichier.
	 */
	public function testPublicRegistryBounds(): void {

		// Un SIREN de collectivité à clé juste, assemblé pour que la lecture de ce fichier ne le voie pas.
		$siren = '20000'.'0172';
		$file = 'registre/Registre.s.php';
		$registries = [$file => 'SIREN des intercommunalités à fiscalité propre'];

		$scan = self::scanCompanyNumbers($file, $registries, [
			1 => "\t".self::REGISTRY_START,
			2 => "\t\t'".$siren."' => ['CC Faucigny - Glières', 'CC'],",
			3 => "\t".self::REGISTRY_END,
			4 => "\t\$epci = '".$siren."';",
		]);

		$this->assertEquals([$file.':4 ('.$siren.')'], $scan['found']);
		$this->assertEquals([], $scan['markers']);
		$this->assertTrue($scan['registry']);

		$scan = self::scanCompanyNumbers($file, $registries, [
			1 => "\t".self::REGISTRY_START,
			2 => "\t\t'".$siren."' => ['CC Faucigny - Glières', 'CC'],",
		]);

		$this->assertEquals([$file.':1 (bloc jamais fermé)'], $scan['markers']);

		$scan = self::scanCompanyNumbers($file, $registries, [
			1 => "\t\t'".$siren."' => ['CC Faucigny - Glières', 'CC'],",
			2 => "\t".self::REGISTRY_END,
		]);

		$this->assertEquals([$file.':1 ('.$siren.')'], $scan['found']);
		$this->assertEquals([$file.':2 (fin sans début)'], $scan['markers']);

		$scan = self::scanCompanyNumbers('registre/Autre.s.php', $registries, [
			1 => "\t".self::REGISTRY_START,
			2 => "\t\t'".$siren."' => ['CC Faucigny - Glières', 'CC'],",
			3 => "\t".self::REGISTRY_END,
		]);

		$this->assertEquals(['registre/Autre.s.php:2 ('.$siren.')'], $scan['found']);
		$this->assertEquals(['registre/Autre.s.php:1 (fichier absent de PUBLIC_REGISTRIES)', 'registre/Autre.s.php:3 (fichier absent de PUBLIC_REGISTRIES)'], $scan['markers']);
		$this->assertFalse($scan['registry']);

	}

	/**
	 * Les SIREN et SIRET possibles d'un fichier, hors de la série fictive, de FICTIVE_NUMBERS et des
	 * blocs d'un registre public déclaré dans $registries, puis les nombres déclarés qu'il porte et les
	 * repères mal posés.
	 */
	private static function scanCompanyNumbers(string $file, array $registries, array $lines): array {

		$found = [];
		$used = [];
		$markers = [];
		$isDeclared = array_key_exists($file, $registries);
		$registry = FALSE;
		$start = NULL;

		foreach($lines as $number => $line) {

			$marker = trim($line);

			if($marker === self::REGISTRY_START or $marker === self::REGISTRY_END) {

				if($isDeclared === FALSE) {
					$markers[] = $file.':'.$number.' (fichier absent de PUBLIC_REGISTRIES)';
				} else if($marker === self::REGISTRY_START) {
					if($start !== NULL) {
						$markers[] = $file.':'.$number.' (début dans un bloc déjà ouvert)';
					}
					$start = $number;
				} else if($start === NULL) {
					$markers[] = $file.':'.$number.' (fin sans début)';
				} else {
					$start = NULL;
					$registry = TRUE;
				}

				continue;

			}

			if($start !== NULL) {
				continue;
			}

			preg_match_all('/(?<![0-9A-Za-z_.])([0-9]{14}|[0-9]{9})(?![0-9A-Za-z_])/', $line, $matches);

			foreach($matches[1] as $value) {

				if(self::isLuhn($value) === FALSE or count(array_unique(str_split($value))) === 1 or str_starts_with($value, '0000000')) {
					continue;
				}

				if(isset(self::FICTIVE_NUMBERS[$value])) {
					$used[$value] = TRUE;
				} else {
					$found[] = $file.':'.$number.' ('.$value.')';
				}

			}

		}

		if($start !== NULL) {
			$markers[] = $file.':'.$start.' (bloc jamais fermé)';
		}

		return [
			'found' => $found,
			'used' => $used,
			'markers' => $markers,
			'registry' => $registry,
		];

	}

	public function testNoRealEmail(): void {

		$found = [];
		$used = [];

		foreach($this->getPublished() as $file => $lines) {

			foreach($lines as $number => $line) {

				preg_match_all('/[A-Za-z0-9._%+-]+@([A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,})/', $line, $matches, PREG_SET_ORDER);

				foreach($matches as [$email, $domain]) {

					if(preg_match(self::EMAIL_DOMAIN, $domain) > 0) {
						continue;
					}

					if(
						isset(self::EMAIL_FILES[$file]) and
						(self::EMAIL_FILE_DOMAINS[$file] ?? $domain) === $domain
					) {
						$used[$file] = TRUE;
					} else {
						$found[] = $file.':'.$number.' ('.$email.')';
					}

				}

			}

		}

		$this->assertEquals([], $found, 'adresse électronique sur un domaine réel dans un chemin publié, la remplacer par une adresse en @example.org, ou déclarer le fichier dans EMAIL_FILES avec la raison pour laquelle ses adresses ne désignent personne : '.implode(' · ', $found));
		$this->assertEquals([], array_keys(array_diff_key(self::EMAIL_FILES, $used)), 'fichier déclaré dans EMAIL_FILES qui ne porte plus d\'adresse hors des domaines réservés, retirer la déclaration');
		$this->assertEquals([], array_keys(array_diff_key(self::EMAIL_FILE_DOMAINS, self::EMAIL_FILES)), 'fichier borné à un domaine dans EMAIL_FILE_DOMAINS sans être déclaré dans EMAIL_FILES, retirer la borne ou déclarer le fichier');

	}

	public function testNoRealStructureId(): void {

		$found = [];
		$used = [];

		// La raison d'une déclaration cite la base qu'elle couvre : lue comme un fichier qui s'en sert, elle se tiendrait elle-même.
		$own = self::getOwnFile();

		foreach($this->getPublished() as $file => $lines) {

			foreach($lines as $number => $line) {

				preg_match_all('/(?<![A-Za-z0-9])structure[=_]([0-9]+)(?![0-9])/', $line, $matches);

				foreach($matches[1] as $id) {

					$id = (int)$id;

					if(in_array($id, \structure\StructureSetting::FIXTURE_STRUCTURES, TRUE)) {
						continue;
					}

					if(isset(self::STRUCTURE_IDS[$id])) {

						if($file !== $own) {
							$used[$id] = TRUE;
						}

					} else {
						$found[] = $file.':'.$number.' (structure '.$id.')';
					}

				}

			}

		}

		$this->assertEquals([], $found, 'identifiant de structure réelle sur un chemin publié, citer une structure du décor par sa constante FixtureLib, ou déclarer l\'identifiant dans STRUCTURE_IDS avec la raison pour laquelle il n\'expose rien : '.implode(' · ', $found));
		$this->assertEquals([], array_keys(array_diff_key(self::STRUCTURE_IDS, $used)), 'identifiant déclaré dans STRUCTURE_IDS que plus aucun fichier publié ne porte, retirer la déclaration');

	}

	public function testNoAuthorName(): void {

		$pattern = self::getAuthorPattern($this->getAuthorNames());

		$found = [];

		foreach($this->getPublished() as $file => $lines) {

			$count = self::countAuthorLines($pattern, $lines);

			if($count > 0) {
				$found[$file] = $count;
			}

		}

		$new = [];
		$stale = [];

		foreach($found as $file => $count) {
			if($count > (self::AUTHOR_NAME_LINES[$file] ?? 0)) {
				$new[] = $file.' ('.$count.' lignes)';
			}
		}

		// L'export vide dans la copie publiée la constante marquée qui porte ces lignes : leur retrait y est voulu, il ne se baisse pas.
		$declared = \dev\SentinelLib::isExport() ? [] : self::AUTHOR_NAME_LINES;

		foreach($declared as $file => $count) {
			if(($found[$file] ?? 0) < $count) {
				$stale[] = $file.' ('.($found[$file] ?? 0).' lignes)';
			}
		}

		$this->assertEquals([], $new, 'nom d\'un auteur du dépôt dans un fichier publié, citer la décision par sa date sans son auteur (« décidé le 2026-10-16 ») : '.implode(' · ', $new));
		$this->assertEquals([], $stale, 'nom d\'auteur retiré, baisser AUTHOR_NAME_LINES au compte trouvé : '.implode(' · ', $stale));

	}

	/**
	 * Un texte publié ne cite pas une structure ni un compte par son numéro : « une structure », avec la
	 * date et le chiffre de la mesure, se suffit (décidé le 2026-11-23). La lecture retient la ligne où
	 * l'un des mots de STRUCTURE_PROSE (structure, ferme, ferme école, utilisateur, user) est suivi d'un
	 * nombre de un à cinq chiffres, précédé ou non de « n° », « # » ou « numéro ». Elle lit la ligne
	 * entière, code et chaînes compris, sur tout fichier lu par getPublished(). Elle écarte une
	 * structure du décor (`StructureSetting::FIXTURE_STRUCTURES`) ou déclarée dans STRUCTURE_IDS, dont
	 * la structure de référence des tests, qui reste citée (décidé le 2026-11-23), et un nombre suivi
	 * de « % », collé ou séparé d'une espace, insécable comprise, qui est une part.
	 *
	 * Aucune ligne ne se déclare, dans les tests comme ailleurs, et le message rouge nomme chaque ligne
	 * trouvée par son fichier et son numéro.
	 *
	 * Le motif est un plancher, pas une preuve d'absence. Il lit plus large que son sujet : une année
	 * derrière « ferme » dans un nom de fichier fabriqué et l'identifiant d'un compte fabriqué derrière
	 * « User # » sont comptés, et une donnée de test qui en porte se réécrit comme la prose. Et il ne
	 * voit pas, ce qui reste à la charge de la relecture : un numéro écrit nu, sans
	 * l'un de ces mots devant lui, entre parenthèses, devant une date ou après « la » ; un numéro de
	 * six chiffres ou plus ; un numéro séparé de son mot par autre chose qu'une espace ; l'identifiant
	 * d'une boutique, d'un catalogue ou d'une vente ; et l'entier d'une valeur marquée
	 * `#[\ClosedSource]` recopié dans un commentaire du fichier qui la déclare.
	 */
	public function testNoStructureIdInProse(): void {

		$known = array_merge(\structure\StructureSetting::FIXTURE_STRUCTURES, array_keys(self::STRUCTURE_IDS));

		$found = [];

		foreach($this->getPublished() as $file => $lines) {
			foreach(self::getStructureProseLines($lines, $known) as $number) {
				$found[] = $file.':'.$number;
			}
		}

		$this->assertEquals([], $found, 'structure ou compte cité par son numéro dans un fichier publié, retirer le numéro et garder la date et le chiffre (« une structure », décidé le 2026-11-23), ou citer une structure du décor par sa constante FixtureLib : '.implode(' · ', $found));

	}

	/**
	 * Le numéro derrière son mot compte, avec ou sans « n° », « # » ou « numéro », et derrière « user »
	 * quel qu'il soit. Une structure connue, une part en « % », un numéro de six chiffres et un mot
	 * collé à un autre ne comptent pas. Les lignes sont assemblées pour que la lecture de ce fichier
	 * ne les voie pas.
	 */
	public function testStructureProseLines(): void {

		$known = [4, 7];

		$this->assertEquals([1, 2, 3, 4, 5, 6], self::getStructureProseLines([
			1 => "\t// Mesuré le 2026-11-23 sur la structure ".'123'." : 12 lignes",
			2 => "\t// La ferme n°".'123'." et les Structures #".'124',
			3 => "\t\$label = 'Ferme école numéro ".'123'."';",
			4 => "\t// L'utilisateur ".'4'." n'a pas ce droit",
			5 => "\tthrow new \\Exception('User #".'7'."');",
			6 => "\t// La structure ".'4'." puis la structure ".'123',
		], $known));

		$this->assertEquals([], self::getStructureProseLines([
			1 => "\t// La structure ".'4'." et la ferme n°".'7'." du décor",
			2 => "\t// Une structure ".'2 %'." du temps, une structure ".'12%'." du reste, une structure ".'12'."\u{202F}% ou ".'12'."\u{A0}%",
			3 => "\t// La structure ".'123456'." et l'infrastructure ".'123',
			4 => "\t// Une structure, 123 lignes, et la structure du ".'12/11',
			5 => "\t\$structure = 123;",
		], $known));

	}

	/**
	 * Les numéros des lignes qui citent une structure ou un compte par son numéro. Une structure de
	 * `$known` ne compte pas ; un compte compte toujours, `$known` ne portant que des numéros de
	 * structure.
	 *
	 * @return array<int>
	 */
	private static function getStructureProseLines(array $lines, array $known): array {

		$found = [];

		foreach($lines as $number => $line) {

			preg_match_all(self::STRUCTURE_PROSE, $line, $matches, PREG_SET_ORDER);

			foreach($matches as $match) {

				$isStructure = (preg_match('/^(structure|ferme)/iu', $match[1]) === 1);

				if($isStructure === FALSE or in_array((int)$match[3], $known, TRUE) === FALSE) {
					$found[] = $number;
					break;
				}

			}

		}

		return $found;

	}

	public function testNoRealIban(): void {

		$found = [];
		$used = [];

		// La déclaration porte chaque IBAN en clair : lue comme un fichier qui s'en sert, elle se tiendrait elle-même.
		$own = self::getOwnFile();

		foreach($this->getPublished() as $file => $lines) {

			foreach(self::scanIbans($lines) as $number => $ibans) {

				foreach($ibans as $iban) {

					if(isset(self::FICTIVE_IBANS[$iban])) {

						if($file !== $own) {
							$used[$iban] = TRUE;
						}

					} else {
						$found[] = $file.':'.$number;
					}

				}

			}

		}

		$this->assertEquals([], $found, 'IBAN français à clé juste sur un chemin publié, fausser sa clé (les deux chiffres qui suivent FR), ou le déclarer dans FICTIVE_IBANS avec la raison pour laquelle il ne désigne aucun compte : '.implode(' · ', $found));
		$this->assertEquals([], array_keys(array_diff_key(self::FICTIVE_IBANS, $used)), 'IBAN déclaré dans FICTIVE_IBANS que plus aucun fichier publié ne porte, retirer la déclaration');

	}

	/**
	 * Un IBAN à clé juste se relève, écrit d'un bloc ou par groupes de quatre, le même à clé fausse
	 * passe, et une suite plus longue qui le contient n'en est pas un.
	 */
	public function testIbanScan(): void {

		// L'exemple des documentations bancaires, que FICTIVE_IBANS déclare.
		$iban = 'FR7630006000011234567890189';
		$grouped = implode(' ', str_split($iban, 4));
		$wrong = 'FR'.'75'.substr($iban, 4);

		$this->assertEquals([1 => [$iban], 2 => [$iban]], self::scanIbans([
			1 => "\t\$iban = '".$iban."';",
			2 => "\tIBAN ".$grouped.", BIC AGRIFRPP",
			3 => "\t\$iban = '".$wrong."';",
			4 => "\t\$reference = 'X".$iban."';",
			5 => "\t\$reference = '".$iban."0';",
		]));

	}

	/**
	 * Les IBAN français à clé modulo 97 juste de chaque ligne, sans leurs espaces : `FR`, deux chiffres
	 * de clé, puis vingt-trois caractères, d'un bloc ou séparés par groupes de quatre.
	 *
	 * @return array<int, array<string>>
	 */
	private static function scanIbans(array $lines): array {

		$found = [];

		foreach($lines as $number => $line) {

			if(str_contains($line, 'FR') === FALSE) {
				continue;
			}

			preg_match_all('/(?<![A-Za-z0-9])FR[0-9]{2}(?: ?[A-Za-z0-9]{4}){5} ?[A-Za-z0-9]{3}(?![A-Za-z0-9])/', $line, $matches);

			foreach($matches[0] as $value) {

				$iban = strtoupper(str_replace(' ', '', $value));

				if(self::isIban($iban)) {
					$found[$number][] = $iban;
				}

			}

		}

		return $found;

	}

	/**
	 * Une décision citée avec son auteur compte, la même citée par sa seule date ne compte pas, et une
	 * mention de copyright non plus. L'auteur est pris dans `git log`, pour que ce fichier n'en nomme
	 * aucun.
	 */
	public function testAuthorNameLines(): void {

		$names = $this->getAuthorNames();
		$name = $names[0];
		$pattern = self::getAuthorPattern($names);

		$this->assertEquals(1, self::countAuthorLines($pattern, [
			1 => "\t// Le lot suivant se fige quand celui-ci se termine (décidé par ".$name." le 2026-10-16)",
		]));

		$this->assertEquals(0, self::countAuthorLines($pattern, [
			1 => "\t// Le lot suivant se fige quand celui-ci se termine (décidé le 2026-10-16)",
			2 => " * Copyright (c) 2014 ".$name,
			3 => "\t\$e".$name."Next = new Element();",
		]));

		$this->assertEquals(2, self::countAuthorLines($pattern, [
			1 => "\t// ".$name.", 2026-10-16 : « une ligne par lot »",
			2 => "\t\$value = 1;",
			3 => "\t\$author = '".$name."';",
		]));

	}

	private static function getAuthorPattern(array $names): string {
		return '/(?<!\\p{L})('.implode('|', array_map(fn($name) => preg_quote($name, '/'), $names)).')(?!\\p{L})/u';
	}

	/**
	 * Le nombre de lignes qui nomment un auteur. Une mention de copyright cite l'auteur d'un code
	 * repris, qui ne se réécrit pas : un auteur du dépôt qui porte le même prénom ne la rend pas
	 * fautive.
	 */
	private static function countAuthorLines(string $pattern, array $lines): int {
		return count(preg_grep($pattern, preg_grep('/Copyright/i', $lines, PREG_GREP_INVERT)));
	}

	/**
	 * Prénoms et noms des auteurs de commit, écrits avec et sans accents. Un identifiant (`dmathieu`,
	 * `MaximeOh`) ne s'écrit pas en prose et reste hors du motif.
	 */
	private function getAuthorNames(): array {

		// La porte de /push et l'export rejouent les sentinelles dans une copie dont l'historique ne
		// porte pas les auteurs (`git init` sans commit, ou un seul commit de l'export) : elles y
		// déposent la liste des auteurs du dépôt d'origine, qui fait foi dès qu'elle existe.
		$authorsFile = \dev\SentinelLib::getRoot().'/.git-authors';

		$output = [];
		$status = 0;

		if(is_file($authorsFile)) {
			$output = file($authorsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
		} else {
			exec('cd '.escapeshellarg(\dev\SentinelLib::getRoot()).' && git log --format=%an 2>/dev/null | sort -u', $output, $status);
		}

		if(is_file($authorsFile) and $output === []) {
			throw new \Exception('.git-authors est vide : sans les auteurs du dépôt, leurs noms ne se cherchent pas');
		}

		if($status !== 0 or $output === []) {
			throw new \Exception('git est indisponible : sans les auteurs du dépôt, leurs noms ne se cherchent pas');
		}

		$names = [];

		foreach($output as $author) {
			foreach(preg_split('/\s+/', $author) as $word) {
				if(preg_match('/^\p{Lu}\p{Ll}{2,}$/u', $word)) {
					$names[$word] = TRUE;
					$names[preg_replace('/\p{Mn}/u', '', \Normalizer::normalize($word, \Normalizer::FORM_D))] = TRUE;
				}
			}
		}

		// Un motif sans nom (`()`) trouverait une place sur chaque ligne : il ne se cherche pas.
		if($names === []) {
			throw new \Exception('aucun des '.count($output).' auteur(s) lu(s) ne porte un prénom ou un nom en toutes lettres, le motif serait vide : déposer la liste des auteurs du dépôt d\'origine dans .git-authors');
		}

		return array_keys($names);

	}

	/**
	 * Une valeur propre à l'exploitant est marquée `#[\ClosedSource]` (`.claude/rules/code.md`,
	 * « Architecture ») : l'export la vide dans la copie publique, `[]` pour une liste, `NULL` pour un
	 * identifiant seul. Lu aux jetons, sur tout `.php` publié ou qui s'ouvre, hors des tests.
	 *
	 * Une liste d'identifiants se reconnaît à l'un de deux signes. Son nom porte un segment de
	 * CLOSED_SOURCE_NAMES et sa valeur un entier littéral, en valeur ou en clé, hors du décor
	 * (`StructureSetting::FIXTURE_STRUCTURES`) et de STRUCTURE_IDS, ou son nom porte `ADMIN` et sa
	 * valeur est un tableau de chaînes. Ou bien elle est le second argument d'un `in_array()` dont le
	 * premier finit par `['id']`, constante, propriété statique ou tableau en ligne, et porte un tel
	 * entier. Un identifiant écrit dans une condition se reconnaît de même, quand un tel entier est
	 * comparé à un `['id']` : il prend la clé `fichier:['id']`. Reconnue, la valeur est marquée, attend
	 * dans CLOSED_SOURCE_PENDING, ou se déclare dans CLOSED_SOURCE_PUBLIC quand elle ne nomme ni
	 * structure ni compte.
	 *
	 * Une valeur marquée est un tableau de littéraux, ou un littéral seul de type nullable (`?int`,
	 * `?string`) qu'aucun lecteur ne compare par `==`, `!=` ou un `in_array()` non strict. Elle est
	 * pleine dans le dépôt de l'équipe et vide dans la copie publique, que l'absence de
	 * `main/subscription/` fait reconnaître. Elle ne se réaffecte pas hors de sa déclaration, que
	 * l'export est seul à vider.
	 *
	 * Ce que la lecture ne voit pas, et qui reste à la charge de la relecture. Une liste que ni son nom
	 * ni son usage ne désignent, lue par exemple par un `in_array()` sur une référence d'API, et un
	 * identifiant seul déclaré sous un nom, qu'aucun signe ne reconnaît : ils se marquent ou entrent
	 * dans CLOSED_SOURCE_PENDING à la main. Une liste lue autrement que par `in_array()`, par
	 * `isset()` sur ses clés ou par un `IN` de l'ORM. Un
	 * identifiant écrit entre guillemets. Une liste de noms hors du segment `ADMIN`. Une liste qui ne
	 * porte que des identifiants du décor ou de STRUCTURE_IDS, que seul le registre tient une fois
	 * marquée. Un identifiant marqué recopié dans une variable avant d'être comparé. Un lecteur lâche
	 * qui n'est pas collé à `==` ou `!=` ni l'un des deux premiers arguments d'un `in_array()` :
	 * `switch`, `array_search()`, `array_keys()`, une valeur mise entre parenthèses. Une valeur
	 * marquée remplie autrement que par `=` sur son nom : `[] =`, une clé, `??=`, `array_push()`,
	 * `$this->` sur une propriété non statique. Une classe nommée par un alias de `use`, que la
	 * sentinelle ne résout pas. Un commentaire entre une valeur marquée et son `=` ou son `;`, sur
	 * lequel l'export s'arrête. Et l'élément vide : `NULL` ne vaut « personne »
	 * que si le lecteur écarte d'abord l'élément vide, dont l'identifiant vaut `NULL` lui aussi et
	 * égalerait le `NULL` de l'export, comme le font `Course::isInTutorialNetwork()` et
	 * `Course::isSubscriptionNetwork()` (`main/learning/module/Course.e.php`).
	 */
	public function testClosedSourceMarked(): void {

		$isPrivate = is_dir(\dev\SentinelLib::getRoot().'/main/subscription');
		$known = array_merge(\structure\StructureSetting::FIXTURE_STRUCTURES, array_keys(self::STRUCTURE_IDS));

		$scans = [];

		foreach($this->getPublishedCode() as $file => $code) {
			$scans[] = self::scanClosedSourceFile($file, $code, $known);
		}

		$scan = self::mergeClosedSource($scans, $isPrivate);

		$marked = array_keys($scan['marked']);

		// La copie publique ne reçoit pas les fichiers d'un chemin privé : leurs entrées n'y sont pas attendues.
		$expected = $isPrivate ? self::CLOSED_SOURCE : array_filter(self::CLOSED_SOURCE, fn(string $key) => MainSetting::isExportPrivate(strstr($key, ':', TRUE)) === FALSE);

		$unregistered = array_values(array_diff($marked, self::CLOSED_SOURCE));
		$unmarked = array_values(array_diff($expected, $marked));
		$lists = array_values(array_diff(array_keys($scan['lists']), array_keys(self::CLOSED_SOURCE_PENDING), array_keys(self::CLOSED_SOURCE_PUBLIC)));
		$public = array_values(array_diff(array_keys(self::CLOSED_SOURCE_PUBLIC), array_keys($scan['lists'])));
		$stale = array_keys(array_filter(self::CLOSED_SOURCE_PENDING, fn(string $key) => ($scan['unmarked'][$key] ?? FALSE) === FALSE, ARRAY_FILTER_USE_KEY));

		$this->assertEquals([], $lists, 'liste d\'identifiants de structures ou de comptes sans marqueur, ou identifiant écrit dans une condition, sous la clé fichier:[\'id\'], la déclarer seule, en littéral, sous #[\ClosedSource], et l\'ajouter à CLOSED_SOURCE (.claude/rules/code.md, « Architecture »), ou, si elle ne nomme ni structure ni compte, la déclarer dans CLOSED_SOURCE_PUBLIC avec ce qu\'elle porte : '.implode(' · ', $lists));
		$this->assertEquals([], $public, 'entrée de CLOSED_SOURCE_PUBLIC que la lecture ne reconnaît plus comme une liste d\'identifiants, la retirer : '.implode(' · ', $public));
		$this->assertEquals([], $scan['inline'], 'liste d\'identifiants écrite en ligne dans un in_array(), la sortir dans une constante déclarée sous #[\ClosedSource] : '.implode(' · ', $scan['inline']));
		$this->assertEquals([], $unregistered, 'valeur marquée #[\ClosedSource] absente du registre, l\'ajouter à CLOSED_SOURCE : '.implode(' · ', $unregistered));
		$this->assertEquals([], $unmarked, 'entrée de CLOSED_SOURCE dont la déclaration ne porte plus #[\ClosedSource]. C\'est le code qui est fautif quand un merge a retiré l\'attribut : le remettre. Une bêta qui se termine retire dans le même commit la déclaration, son marqueur et cette entrée : '.implode(' · ', $unmarked));
		$this->assertEquals([], $stale, 'entrée de CLOSED_SOURCE_PENDING que plus rien ne justifie, la retirer : sa déclaration a disparu, ne porte plus d\'identifiant, ou porte maintenant le marqueur : '.implode(' · ', $stale));
		$this->assertEquals([], $scan['spelling'], 'marqueur écrit autrement que #[\ClosedSource] seul, sans sa barre, dans une autre casse, relatif à namespace ou avec des arguments. L\'écrire #[\ClosedSource] : l\'export s\'arrête sur toute autre écriture : '.implode(' · ', $scan['spelling']));
		$this->assertEquals([], $scan['misplaced'], '#[\ClosedSource] posé ailleurs que sur une constante de classe ou une propriété qui porte sa valeur, le poser sur la déclaration, ou posé deux fois sur la même, n\'en garder qu\'un : '.implode(' · ', $scan['misplaced']));
		$this->assertEquals([], $scan['shape'], 'valeur marquée #[\ClosedSource] qui n\'est ni un tableau de littéraux ni un littéral seul de type nullable (?int, ?string). Une constante qui choisit selon l\'environnement ne se marque pas, elle compose ses listes marquées : '.implode(' · ', $scan['shape']));
		$this->assertEquals([], $scan['filling'], $isPrivate ?
			'valeur marquée #[\ClosedSource] vide dans le dépôt de l\'équipe, où elle est pleine. Une bêta qui se termine retire dans le même commit la déclaration, son marqueur et son entrée de CLOSED_SOURCE : '.implode(' · ', $scan['filling']) :
			'valeur marquée #[\ClosedSource] encore pleine dans la copie publique, que l\'export devait vider : '.implode(' · ', $scan['filling'])
		);
		$this->assertEquals([], $scan['assigned'], 'valeur marquée #[\\ClosedSource] réaffectée hors de sa déclaration, que l\'export ne vide pas : poser la valeur dans la déclaration marquée et retirer l\'affectation : '.implode(' · ', $scan['assigned']));
		$this->assertEquals([], $scan['readers'], 'identifiant marqué #[\ClosedSource] comparé par ==, != ou un in_array() non strict, le comparer par ===, ou passer TRUE en troisième argument de in_array() : dans la copie publique il vaut NULL, que la comparaison lâche égale à 0 et à la chaîne vide : '.implode(' · ', $scan['readers']));

	}

	/**
	 * Chaque refus de la lecture sur un code fabriqué : la liste reconnue à son nom, à son usage ou
	 * écrite en ligne, l'identifiant écrit dans une condition, le marqueur mal écrit ou mal posé, la
	 * valeur marquée qui n'a pas l'une des deux formes, vide dans le dépôt de l'équipe ou pleine dans
	 * la copie, réaffectée hors de sa déclaration, et l'identifiant comparé sans rigueur.
	 */
	public function testClosedSourceScan(): void {

		$known = [4, 7];

		$scan = fn(string $code, bool $isPrivate = TRUE) => self::mergeClosedSource([
			self::scanClosedSourceFile('registre/Registre.s.php', "<?php\nnamespace registre;\nclass RegistreSetting {\n".$code."\n}\n", $known)
		], $isPrivate);

		$key = fn(string $name) => 'registre/Registre.s.php:'.$name;

		// Reconnue à son nom et à sa valeur, en valeur ou en clé, et pas sur le seul décor. L'identifiant seul ne l'est pas, mais il justifie une attente.
		$found = $scan("\tconst STRUCTURE_BETA = [4, 123456];\n\tconst CLOSING_USERS = [123456 => ['a']];\n\tconst FIXTURE_STRUCTURES = [4, 7];\n\tconst ADMIN = ['a', 'b'];\n\tconst ROLE_ADMIN = 'admin';\n\tconst USER_LENGTH = [];\n\tpublic static ?int \$structureTutorial = (LIME_ENV === ENV_DEV) ? NULL : 123456;");

		$this->assertEquals([$key('STRUCTURE_BETA'), $key('CLOSING_USERS'), $key('ADMIN')], array_keys($found['lists']));
		$this->assertEquals([], $found['marked']);
		$this->assertTrue($found['unmarked'][$key('STRUCTURE_BETA')]);
		$this->assertTrue($found['unmarked'][$key('$structureTutorial')]);
		$this->assertFalse($found['unmarked'][$key('FIXTURE_STRUCTURES')]);

		// Reconnue à son usage, par la constante, la propriété ou le tableau en ligne, qu'un define() nomme.
		$found = $scan("\tconst SET_ASIDE = [123456];\n\tpublic static array \$closed = [123456];\n\tconst COUNTRIES = ['FR'];\n\tpublic static function has(\$e): bool {\n\t\tdefine('FEATURE', in_array(\$e['id'], [123456, 123457]));\n\t\treturn in_array(\$e['id'], self::SET_ASIDE) or in_array(\$e['id'], RegistreSetting::\$closed, TRUE) or in_array(\$e['id'], self::COUNTRIES) or in_array(\$e['id'], [123456]) or in_array(\$e['type'], [123456]) or in_array(\$e['id'], self::OPENINGS[\$e['type']] ?? [], TRUE);\n\t}\n\tconst OPENINGS = [123456 => [123457]];");

		$this->assertEquals([$key('SET_ASIDE'), $key('$closed'), $key('OPENINGS'), $key('FEATURE')], array_keys($found['lists']));
		$this->assertEquals(['registre/Registre.s.php:9'], $found['inline']);

		// L'identifiant écrit dans une condition, d'un côté ou de l'autre, et pas celui du décor.
		$found = $scan("\tpublic static function has(\$e): bool {\n\t\treturn \$e['id'] !== 123456 or 123457 == \$e['user']['id'] or \$e['id'] === 4 or \$e['count'] === 123456;\n\t}");

		$this->assertEquals([$key('[\'id\']')], array_keys($found['lists']));
		$this->assertEquals([[], []], [$scan("\tpublic static function has(\$e): bool {\n\t\treturn \$e['id'] === 4 or \$e['count'] === 123456 or 123456 === \$e['count'];\n\t}")['lists'], $found['inline']]);

		// Marquée dans les deux formes : rien à redire, et plus rien à reconnaître.
		$found = $scan("\t#[\\ClosedSource]\n\tconst STRUCTURE_BETA = [123456, 'a' => 123457];\n\t#[\\ClosedSource]\n\tpublic static ?int \$structureTutorial = 123456;\n\t#[\\ClosedSource]\n\tconst ?string OWNER = 'a';");

		$this->assertEquals([$key('STRUCTURE_BETA'), $key('$structureTutorial'), $key('OWNER')], array_keys($found['marked']));
		$this->assertEquals([[], [], [], [], [], [], [], []], [$found['lists'], $found['inline'], $found['spelling'], $found['misplaced'], $found['shape'], $found['filling'], $found['assigned'], $found['readers']]);

		// Le marqueur sans barre, et celui qui ne coiffe ni constante ni propriété.
		$found = $scan("\t#[ClosedSource]\n\tconst STRUCTURE_BETA = [123456];\n\t#[\\ClosedSource]\n\tpublic static function get(): array {\n\t\treturn [];\n\t}");

		$this->assertEquals(['registre/Registre.s.php:4'], $found['spelling']);
		$this->assertEquals(['registre/Registre.s.php:6'], $found['misplaced']);
		$this->assertEquals([$key('STRUCTURE_BETA')], array_keys($found['marked']));

		// Les autres écritures que l'export refuse : une autre casse, que PHP résout vers la même classe, le nom relatif à namespace, des arguments. Une seule écriture fautive dans un groupe suffit, où qu'elle soit.
		$found = $scan("\t#[\\closedsource]\n\tconst STRUCTURE_BETA = [123456];\n\t#[\\CLOSEDSOURCE]\n\tconst USERS = [123456];\n\t#[namespace\\ClosedSource]\n\tconst BETA_USERS = [123456];\n\t#[\\ClosedSource(123456)]\n\tconst PILOTS = [123456];\n\t#[\\Deprecated, \\ClosedSource]\n\tconst OWNERS = ['a'];\n\t#[\\closedsource, \\ClosedSource]\n\tconst BETA = [123456];\n\t#[\\ClosedSource, namespace\\ClosedSource]\n\tconst BETA_OWNERS = ['a'];\n\t#[\\ClosedSource(123456), \\ClosedSource]\n\tconst BETA_PILOTS = [123456];");

		$this->assertEquals(['registre/Registre.s.php:4', 'registre/Registre.s.php:6', 'registre/Registre.s.php:8', 'registre/Registre.s.php:10', 'registre/Registre.s.php:14', 'registre/Registre.s.php:16', 'registre/Registre.s.php:18'], $found['spelling']);
		$this->assertEquals([$key('STRUCTURE_BETA'), $key('USERS'), $key('BETA_USERS'), $key('PILOTS'), $key('OWNERS'), $key('BETA'), $key('BETA_OWNERS'), $key('BETA_PILOTS')], array_keys($found['marked']));
		$this->assertEquals([], $found['lists']);

		// Le groupe borné et sa cible lus comme l'export : un attribut qui enferme celui d'une closure ou une chaîne interpolée ne ferme pas le groupe à sa place, la déclaration se trouve passé les groupes qui suivent le marqueur, et un second marqueur sur la même déclaration est refusé.
		$found = $scan("\t#[\\Foo(#[\\Bar] static function() {}), \\ClosedSource]\n\tconst USERS = [123456];\n\t#[\\Foo(static function() { return \"{\$a}\".\"\${b}\"; }), \\ClosedSource]\n\tconst OWNERS = [123456];\n\t#[\\ClosedSource]\n\t#[\\Deprecated]\n\tconst STRUCTURE_BETA = [123456];\n\t#[\\ClosedSource] #[\\Foo] public static ?int \$structureTutorial = 123456;\n\t#[\\ClosedSource]\n\t#[\\ClosedSource]\n\tconst BETA_USERS = [123456];");

		$this->assertEquals([$key('USERS'), $key('OWNERS'), $key('STRUCTURE_BETA'), $key('$structureTutorial'), $key('BETA_USERS')], array_keys($found['marked']));
		$this->assertEquals([[], ['registre/Registre.s.php:13'], []], [$found['spelling'], $found['misplaced'], $found['lists']]);

		// La valeur marquée qui n'est pas un littéral : un ternaire, un étalement, un identifiant seul sans type nullable.
		$found = $scan("\t#[\\ClosedSource]\n\tconst STRUCTURE_BETA = (LIME_ENV === ENV_DEV) ? [4] : [123456];\n\t#[\\ClosedSource]\n\tconst USERS = [...self::STRUCTURE_BETA, 123456];\n\t#[\\ClosedSource]\n\tconst SAS_STRUCTURE = 123456;\n\t#[\\ClosedSource]\n\tpublic static ?int \$structureTutorial;");

		$this->assertEquals([$key('STRUCTURE_BETA'), $key('USERS'), $key('SAS_STRUCTURE'), $key('$structureTutorial')], $found['shape']);

		// Vide dans le dépôt de l'équipe, pleine dans la copie publique.
		$code = "\t#[\\ClosedSource]\n\tconst STRUCTURE_BETA = [];\n\t#[\\ClosedSource]\n\tpublic static ?int \$structureTutorial = NULL;\n\t#[\\ClosedSource]\n\tconst USERS = [123456];";

		$this->assertEquals([$key('STRUCTURE_BETA'), $key('$structureTutorial')], $scan($code)['filling']);
		$this->assertEquals([$key('USERS')], $scan($code, FALSE)['filling']);
		$this->assertEquals([], $scan($code)['shape']);

		// L'identifiant marqué comparé sans rigueur, et la liste marquée qu'un in_array() lit sans risque.
		$found = $scan("\t#[\\ClosedSource]\n\tpublic static ?int \$structureTutorial = 123456;\n\t#[\\ClosedSource]\n\tconst USERS = [123456];\n\tpublic static function has(\$e, array \$ids): bool {\n\t\treturn \$e['id'] == self::\$structureTutorial or self::\$structureTutorial != \$e['id'] or in_array(self::\$structureTutorial, \$ids) or in_array(\$e['id'], self::USERS) or \$e['id'] === self::\$structureTutorial or in_array(self::\$structureTutorial, \$ids, TRUE);\n\t}");

		$this->assertEquals(['registre/Registre.s.php:9 ($structureTutorial)', 'registre/Registre.s.php:9 ($structureTutorial)', 'registre/Registre.s.php:9 ($structureTutorial)'], $found['readers']);

		// La valeur marquée réaffectée ailleurs, que l'export laisserait pleine.
		$found = $scan("\t#[\\ClosedSource]\n\tpublic static ?int \$structureTutorial = 123456;\n\tpublic static ?int \$limit = 5;\n\tpublic static function set(): void {\n\t\tself::\$structureTutorial = 123457;\n\t\tself::\$limit = 123457;\n\t}");

		$this->assertEquals([$key('$structureTutorial')], $found['assigned']);
		$this->assertEquals([], $found['lists']);

	}

	/**
	 * Ce qu'un fichier déclare et lit : ses constantes, ses propriétés et ses affectations statiques
	 * avec ce que porte leur valeur, les marqueurs mal écrits ou mal posés, les `in_array()` sur un
	 * identifiant et les comparaisons lâches. `mergeClosedSource()` rapproche ensuite les fichiers, une
	 * liste se lisant souvent hors du fichier qui la déclare.
	 */
	private static function scanClosedSourceFile(string $file, string $code, array $known): array {

		$tokens = \dev\SentinelLib::getTokens($code);
		$count = count($tokens);
		$namespace = \dev\SentinelLib::getNamespace($tokens);

		$scan = [
			'declarations' => [],
			'usages' => [],
			'inline' => [],
			'loose' => [],
			'spelling' => [],
			'misplaced' => [],
		];

		$class = NULL;
		$classDepth = NULL;
		$isClassOpening = FALSE;
		$braces = 0;
		$parentheses = 0;
		$attributes = [];
		$defines = [];
		$inline = [];

		$resolve = function(array $token) use ($namespace, &$class): ?string {

			[$type, $text] = $token;

			if($type === T_STATIC or ($type === T_STRING and strtolower($text) === 'self')) {
				return $class;
			}

			if($type === T_NAME_FULLY_QUALIFIED) {
				return substr($text, 1);
			}

			if($type === T_STRING or $type === T_NAME_QUALIFIED) {
				return ($namespace === '') ? $text : $namespace.'\\'.$text;
			}

			return NULL;

		};

		for($i = 0; $i < $count; $i++) {

			[$type, $text, $line] = $tokens[$i];
			$next = $tokens[$i + 1][0] ?? NULL;
			$previous = $tokens[$i - 1][0] ?? NULL;

			if($type === '{' or $type === T_CURLY_OPEN or $type === T_DOLLAR_OPEN_CURLY_BRACES) {

				$braces++;

				if($isClassOpening) {
					$classDepth = $braces;
					$isClassOpening = FALSE;
				}

			} else if($type === '}') {

				if($classDepth === $braces) {
					$classDepth = NULL;
				}

				$braces--;

			} else if($type === '(') {
				$parentheses++;
			} else if($type === ')') {
				$parentheses--;
			} else if(in_array($type, [T_CLASS, T_TRAIT, T_INTERFACE, T_ENUM], TRUE) and $next === T_STRING and $previous !== T_DOUBLE_COLON) {

				$class = ($namespace === '') ? $tokens[$i + 1][1] : $namespace.'\\'.$tokens[$i + 1][1];
				$isClassOpening = TRUE;

			} else if($type === T_ATTRIBUTE) {

				$end = self::getClosedSourceEnd($tokens, $i + 1, [']']);
				$isExact = NULL;

				// Lu sans égard à la casse, comme PHP résout un nom de classe, et sous sa forme relative à `namespace` : l'export s'arrête sur tout ce qui n'est pas `\ClosedSource` seul.
				for($j = $i + 1; $j < $end; $j++) {
					if(in_array($tokens[$j][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], TRUE) and preg_match('/(^|\\\\)ClosedSource$/i', $tokens[$j][1]) === 1) {
						$isExact = (($isExact ?? TRUE) and $tokens[$j][1] === '\\ClosedSource' and $tokens[$j + 1][0] !== '(');
					}
				}

				if($isExact === FALSE) {
					$scan['spelling'][] = $file.':'.$line;
				}

				if($isExact !== NULL) {

					$target = self::getClosedSourceTarget($tokens, $end + 1);

					// Un second marqueur sur la même déclaration prendrait la place du premier sans laisser de trace, et l'export s'arrête dessus.
					if(isset($attributes[$target])) {
						$scan['misplaced'][] = $file.':'.$line;
					} else {
						$attributes[$target] = $file.':'.$line;
					}

				}

				$i = $end;

			} else if($type === T_CONST and $parentheses === 0 and $previous !== T_USE) {

				// Entre `const` et son `=` : un type, au plus une union de quelques noms, puis le nom.
				for($equal = $i + 1; $equal < $count and $equal < $i + 8 and $tokens[$equal][0] !== '=' and $tokens[$equal][0] !== ';'; $equal++) {
				}

				if(($tokens[$equal][0] ?? NULL) === '=' and $tokens[$equal - 1][0] === T_STRING) {

					$end = self::getClosedSourceEnd($tokens, $equal + 1, [';']);
					$name = $tokens[$equal - 1][1];

					$scan['declarations'][] = [
						'key' => $file.':'.$name,
						'symbol' => ($class ?? $namespace).'::'.$name,
						'isDeclared' => TRUE,
						'isMarked' => isset($attributes[$i]),
					] + self::describeClosedSource($name, array_slice($tokens, $i + 1, $equal - $i - 2), array_slice($tokens, $equal + 1, $end - $equal - 1), $known);

					unset($attributes[$i]);

				}

			} else if($type === T_VARIABLE and $classDepth === $braces and $parentheses === 0 and ($next === '=' or isset($attributes[$i]))) {

				for($start = $i; $start > 0 and in_array($tokens[$start - 1][0], ['?', '|', T_STRING, T_ARRAY, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], TRUE); $start--) {
				}

				$end = ($next === '=') ? self::getClosedSourceEnd($tokens, $i + 2, [';']) : $i + 1;

				$scan['declarations'][] = [
					'key' => $file.':'.$text,
					'symbol' => $class.'::'.$text,
					'isDeclared' => TRUE,
					'isMarked' => isset($attributes[$i]),
				] + self::describeClosedSource($text, array_slice($tokens, $start, $i - $start), array_slice($tokens, $i + 2, max(0, $end - $i - 2)), $known);

				unset($attributes[$i]);

			} else if($type === T_DOUBLE_COLON and ($next === T_VARIABLE or $next === T_STRING) and ($tokens[$i + 2][0] ?? NULL) !== '(') {

				$owner = $resolve($tokens[$i - 1]);
				$name = $tokens[$i + 1][1];
				$after = $tokens[$i + 2][0] ?? NULL;

				if($owner !== NULL) {

					if($next === T_VARIABLE and $after === '=') {

						$end = self::getClosedSourceEnd($tokens, $i + 3, [';']);

						$scan['declarations'][] = [
							'key' => $file.':'.$name,
							'symbol' => $owner.'::'.$name,
							'isDeclared' => FALSE,
							'isMarked' => FALSE,
						] + self::describeClosedSource($name, [], array_slice($tokens, $i + 3, $end - $i - 3), $known);

					}

					if(in_array($after, [T_IS_EQUAL, T_IS_NOT_EQUAL], TRUE) or in_array($tokens[$i - 2][0] ?? NULL, [T_IS_EQUAL, T_IS_NOT_EQUAL], TRUE)) {
						$scan['loose'][] = [$owner.'::'.$name, $file.':'.$line.' ('.$name.')'];
					}

				}

			} else if(
				(($type === T_STRING and strtolower($text) === 'in_array') or ($type === T_NAME_FULLY_QUALIFIED and strtolower($text) === '\\in_array')) and
				$next === '(' and
				in_array($previous, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], TRUE) === FALSE
			) {

				$arguments = self::getClosedSourceArguments($tokens, $i + 1);

				if(count($arguments) < 2) {
					continue;
				}

				$isStrict = (count($arguments[2] ?? []) === 1 and strtoupper($arguments[2][0][1]) === 'TRUE');
				$isIdentifier = array_map(fn(array $token) => $token[1], array_slice($arguments[0], -3)) === ['[', '\'id\'', ']'];

				foreach([$arguments[0], $arguments[1]] as $position => $argument) {

					// Une liste rangée par clé se lit par `self::LISTE[$clé] ?? []` : la référence ouvre l'argument sans le remplir.
					$isReference = (count($argument) >= 3 and $argument[1][0] === T_DOUBLE_COLON and in_array($argument[2][0], [T_STRING, T_VARIABLE], TRUE) and ($argument[3][0] ?? NULL) !== '(');
					$owner = $isReference ? $resolve($argument[0]) : NULL;

					if($owner === NULL) {
						continue;
					}

					if($isStrict === FALSE and count($argument) === 3) {
						$scan['loose'][] = [$owner.'::'.$argument[2][1], $file.':'.$line.' ('.$argument[2][1].')'];
					}

					if($position === 1 and $isIdentifier) {
						$scan['usages'][] = $owner.'::'.$argument[2][1];
					}

				}

				if($isIdentifier and ($arguments[1][0][0] ?? NULL) === '[' and self::describeClosedSource('', [], $arguments[1], $known)['hasListed']) {
					$inline[$i] = $line;
				}

			} else if($type === T_LNUMBER and in_array((int)$text, $known, TRUE) === FALSE and self::isClosedSourceComparison($tokens, $i)) {

				// Un identifiant écrit dans une condition n'a pas de nom : le fichier en tient lieu, sous une clé unique.
				$scan['declarations'][] = [
					'key' => $file.':[\'id\']',
					'symbol' => NULL,
					'isDeclared' => FALSE,
					'isMarked' => FALSE,
					'hasIdentifier' => TRUE,
					'hasListed' => TRUE,
					'isNamed' => TRUE,
					'shape' => 'other',
					'isEmpty' => FALSE,
				];

			} else if($type === T_STRING and strtolower($text) === 'define' and $next === '(' and ($tokens[$i + 2][0] ?? NULL) === T_CONSTANT_ENCAPSED_STRING and ($tokens[$i + 3][0] ?? NULL) === ',') {

				$end = \dev\SentinelLib::getClosing($tokens, $i + 1);
				$name = substr($tokens[$i + 2][1], 1, -1);

				$defines[] = [$i, $end, $name];

				$scan['declarations'][] = [
					'key' => $file.':'.$name,
					'symbol' => NULL,
					'isDeclared' => FALSE,
					'isMarked' => FALSE,
				] + self::describeClosedSource($name, [], array_slice($tokens, $i + 4, $end - $i - 4), $known);

			}

		}

		// Un tableau en ligne prend le nom de la constante que son define() pose, sinon il n'en a aucun.
		foreach($inline as $position => $line) {

			$name = NULL;

			foreach($defines as [$start, $end, $defined]) {
				if($position > $start and $position < $end) {
					$name = $defined;
				}
			}

			if($name === NULL) {
				$scan['inline'][] = $file.':'.$line;
			} else {
				$scan['usages'][] = $file.':'.$name;
			}

		}

		$scan['misplaced'] = array_merge($scan['misplaced'], array_values($attributes));

		return $scan;

	}

	/**
	 * Ce que porte une valeur déclarée. `shape` vaut `list` pour un tableau de littéraux, `scalar` pour
	 * un littéral seul, ou `NULL`, sous un type nullable, `other` pour tout le reste : un ternaire, un
	 * étalement, une autre constante, un identifiant sans type nullable.
	 */
	private static function describeClosedSource(string $name, array $types, array $value, array $known): array {

		$hasIdentifier = FALSE;
		$hasListed = FALSE;
		$depth = 0;

		foreach($value as [$type, $text]) {

			if($type === '[') {
				$depth++;
			} else if($type === ']') {
				$depth--;
			} else if($type === T_LNUMBER and in_array((int)$text, $known, TRUE) === FALSE) {
				$hasIdentifier = TRUE;
				$hasListed = ($hasListed or $depth > 0);
			}

		}

		$last = count($value) - 1;
		$isArray = ($last >= 1 and $value[0][0] === '[' and \dev\SentinelLib::getClosing($value, 0) === $last);
		$inner = $isArray ? array_column(array_slice($value, 1, -1), 0) : [];

		$isList = ($isArray and array_diff($inner, ['[', ']', ',', T_DOUBLE_ARROW, T_LNUMBER, T_CONSTANT_ENCAPSED_STRING]) === []);
		$isNull = ($last === 0 and $value[0][0] === T_STRING and strtoupper($value[0][1]) === 'NULL');
		$isNullable = (
			count($types) >= 2 and
			$types[count($types) - 2][0] === '?' and
			in_array(strtolower($types[count($types) - 1][1]), ['int', 'string'], TRUE)
		);
		$isScalar = ($last === 0 and $isNullable and ($isNull or in_array($value[0][0], [T_LNUMBER, T_CONSTANT_ENCAPSED_STRING], TRUE)));

		$segments = str_starts_with($name, '$') ?
			array_map(strtoupper(...), preg_split('/(?<=[a-z0-9])(?=[A-Z])/', substr($name, 1))) :
			explode('_', $name);

		$isNamed = (
			(array_intersect($segments, self::CLOSED_SOURCE_NAMES) !== [] and $hasListed) or
			(in_array('ADMIN', $segments, TRUE) and $isList and $inner !== [] and array_diff($inner, [',', T_CONSTANT_ENCAPSED_STRING]) === [])
		);

		return [
			'hasIdentifier' => $hasIdentifier,
			'hasListed' => $hasListed,
			'isNamed' => $isNamed,
			'shape' => $isList ? 'list' : ($isScalar ? 'scalar' : 'other'),
			'isEmpty' => ($isList and $inner === []) or ($isScalar and $isNull),
		];

	}

	/**
	 * Le relevé de tous les fichiers, rapproché : les valeurs marquées, les listes reconnues qui ne le
	 * sont pas, ce que chaque déclaration non marquée porte encore, et les refus de forme.
	 */
	private static function mergeClosedSource(array $scans, bool $isPrivate): array {

		$merged = [
			'marked' => [],
			'lists' => [],
			'unmarked' => [],
			'inline' => [],
			'spelling' => [],
			'misplaced' => [],
			'shape' => [],
			'filling' => [],
			'assigned' => [],
			'readers' => [],
		];

		$symbols = [];
		$scalars = [];

		foreach($scans as $scan) {

			foreach($scan['declarations'] as $declaration) {

				$key = $declaration['key'];

				if($declaration['isDeclared']) {
					$symbols[$declaration['symbol']] = $declaration;
				}

				if($declaration['isMarked']) {

					$merged['marked'][$key] = TRUE;

					if($declaration['shape'] === 'other') {
						$merged['shape'][] = $key;
					} else if($declaration['isEmpty'] === $isPrivate) {
						$merged['filling'][] = $key;
					}

					if($declaration['shape'] === 'scalar') {
						$scalars[$declaration['symbol']] = TRUE;
					}

				} else {

					$merged['unmarked'][$key] = (($merged['unmarked'][$key] ?? FALSE) or $declaration['hasIdentifier'] or $declaration['isNamed']);

					if($declaration['isNamed']) {
						$merged['lists'][$key] = TRUE;
					}

				}

			}

			foreach(['inline', 'spelling', 'misplaced'] as $refusal) {
				$merged[$refusal] = array_merge($merged[$refusal], $scan[$refusal]);
			}

		}

		foreach($scans as $scan) {

			foreach($scan['usages'] as $usage) {

				// Un tableau en ligne arrive sous la clé de son define(), une constante ou une propriété sous son symbole.
				$declaration = $symbols[$usage] ?? NULL;

				if($declaration === NULL) {

					if(isset($merged['unmarked'][$usage])) {
						$merged['lists'][$usage] = TRUE;
					}

				} else if($declaration['isMarked'] === FALSE and $declaration['hasListed']) {
					$merged['lists'][$declaration['key']] = TRUE;
				}

			}

			// Une valeur marquée ne se réaffecte pas : l'export vide sa déclaration, pas l'instruction qui la remplit ailleurs.
			foreach($scan['declarations'] as $declaration) {

				if($declaration['isDeclared'] === FALSE and $declaration['symbol'] !== NULL and ($symbols[$declaration['symbol']]['isMarked'] ?? FALSE)) {
					$merged['assigned'][] = $declaration['key'];
					unset($merged['lists'][$declaration['key']]);
				}

			}

			foreach($scan['loose'] as [$symbol, $place]) {
				if(isset($scalars[$symbol])) {
					$merged['readers'][] = $place;
				}
			}

		}

		return $merged;

	}

	/**
	 * L'entier en `$position` est comparé à l'identifiant d'un élément : `…['id'] === 12` ou
	 * `12 === …['id']`, la comparaison stricte ou non, l'élément lu jusqu'à la fin de son opérande.
	 */
	private static function isClosedSourceComparison(array $tokens, int $position): bool {

		$comparisons = [T_IS_IDENTICAL, T_IS_NOT_IDENTICAL, T_IS_EQUAL, T_IS_NOT_EQUAL];
		$texts = fn(int $from) => array_map(fn(array $token) => $token[1], array_slice($tokens, max(0, $from), 3));

		if(in_array($tokens[$position - 1][0] ?? NULL, $comparisons, TRUE)) {
			return $texts($position - 4) === ['[', '\'id\'', ']'];
		}

		if(in_array($tokens[$position + 1][0] ?? NULL, $comparisons, TRUE) === FALSE) {
			return FALSE;
		}

		for($i = $position + 2; isset($tokens[$i]) and in_array($tokens[$i][0], [T_VARIABLE, T_STRING, T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_CONSTANT_ENCAPSED_STRING, '[', ']'], TRUE); $i++) {
		}

		return $texts($i - 3) === ['[', '\'id\'', ']'];

	}

	/**
	 * La position du premier jeton de `$closing` hors de toute parenthèse, crochet, accolade ou groupe
	 * d'attributs ouvert depuis `$position` : le `;` qui clôt une valeur, le `]` qui ferme un groupe
	 * d'attributs. Un groupe enfermé, celui d'une closure passée en argument, se ferme par son propre `]`,
	 * et une accolade d'interpolation (`"{$a}"`, `"${a}"`) ouvre sous un autre jeton que `{`.
	 */
	private static function getClosedSourceEnd(array $tokens, int $position, array $closing): int {

		$depth = 0;
		$count = count($tokens);

		for($i = $position; $i < $count; $i++) {

			$type = $tokens[$i][0];

			if($depth === 0 and in_array($type, $closing, TRUE)) {
				return $i;
			}

			if(in_array($type, ['(', '[', '{', T_ATTRIBUTE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {
				$depth++;
			} else if($type === ')' or $type === ']' or $type === '}') {

				if($depth === 0) {
					return $i;
				}

				$depth--;

			}

		}

		return $count - 1;

	}

	/**
	 * La position de la déclaration qu'un groupe d'attributs coiffe : le `const`, ou la variable d'une
	 * propriété, passé les groupes d'attributs qui suivent, ses modificateurs et son type.
	 */
	private static function getClosedSourceTarget(array $tokens, int $position): int {

		while(($tokens[$position][0] ?? NULL) === T_ATTRIBUTE) {
			$position = self::getClosedSourceEnd($tokens, $position + 1, [']']) + 1;
		}

		$skipped = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_FINAL, T_STATIC, T_READONLY, T_VAR, '?', '|', T_STRING, T_ARRAY, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED];

		for($i = $position; isset($tokens[$i + 1]) and in_array($tokens[$i][0], $skipped, TRUE); $i++) {
		}

		return $i;

	}

	/**
	 * Les arguments de l'appel dont la parenthèse ouvre en `$position`, chacun en jetons.
	 *
	 * @return array<int, array>
	 */
	private static function getClosedSourceArguments(array $tokens, int $position): array {

		$end = \dev\SentinelLib::getClosing($tokens, $position);
		$arguments = [[]];
		$depth = 0;

		for($i = $position + 1; $i < $end; $i++) {

			$type = $tokens[$i][0];

			if($type === '(' or $type === '[' or $type === '{') {
				$depth++;
			} else if($type === ')' or $type === ']' or $type === '}') {
				$depth--;
			}

			if($type === ',' and $depth === 0) {
				$arguments[] = [];
			} else {
				$arguments[array_key_last($arguments)][] = $tokens[$i];
			}

		}

		return $arguments;

	}

	/**
	 * Le code de chaque fichier PHP lu, publié ou qui s'ouvre, hors des tests, un fichier à la fois.
	 */
	private function getPublishedCode(): \Generator {

		foreach(array_keys($this->requireTracked()) as $file) {

			if(
				str_ends_with($file, '.php') === FALSE or
				str_contains('/'.$file, '/test/') or
				self::isRead($file) === FALSE or
				self::isThirdParty($file)
			) {
				continue;
			}

			$path = \dev\SentinelLib::getRoot().'/'.$file;

			if(is_file($path)) {
				yield $file => file_get_contents($path);
			}

		}

	}

	/** Le chemin de ce fichier, tel que `getPublished()` le rend. */
	private static function getOwnFile(): string {
		return substr(__FILE__, strlen(\dev\SentinelLib::getRoot()) + 1);
	}

	/**
	 * Les lignes de chaque fichier lu, publié ou qui s'ouvre, numérotées à partir de 1, sans les
	 * fichiers binaires, un fichier à la fois. Gardées toutes ensemble, elles pèsent plus de cent
	 * mégaoctets, que la passe des sentinelles porterait jusqu'à sa fin : chaque test relit donc les
	 * fichiers plutôt que de les garder.
	 */
	private function getPublished(): \Generator {

		foreach(array_keys($this->requireTracked()) as $file) {

			if(
				self::isRead($file) === FALSE or
				self::isThirdParty($file) or
				in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::BINARY, TRUE)
			) {
				continue;
			}

			$path = \dev\SentinelLib::getRoot().'/'.$file;

			if(is_file($path) === FALSE) {
				continue;
			}

			$content = file_get_contents($path);

			if(str_contains(substr($content, 0, 8000), "\0")) {
				continue;
			}

			$lines = explode("\n", $content);

			yield $file => array_combine(range(1, count($lines)), $lines);

		}

	}

	/**
	 * Un fichier est lu quand il est publié.
	 */
	private static function isRead(string $file): bool {
		return MainSetting::isExportPrivate($file) === FALSE;
	}

	private function requireTracked(): array {

		$tracked = \dev\SentinelLib::getTracked();

		if($tracked === NULL) {
			throw new \Exception('git est indisponible : sans la liste des fichiers suivis, ce qui sera publié ne se lit pas');
		}

		return $tracked;

	}

	private static function isThirdParty(string $file): bool {

		foreach(self::THIRD_PARTY as $directory) {
			if(str_contains('/'.$file, $directory)) {
				return TRUE;
			}
		}

		return str_ends_with($file, 'composer.lock');

	}

	/**
	 * La clé d'un IBAN : ses quatre premiers caractères reportés à la fin, chaque lettre remplacée par
	 * son rang plus neuf, le nombre obtenu vaut 1 modulo 97.
	 */
	private static function isIban(string $iban): bool {

		$remainder = 0;

		foreach(str_split(substr($iban, 4).substr($iban, 0, 4)) as $character) {

			$digits = ctype_digit($character) ? $character : (string)(ord($character) - 55);

			foreach(str_split($digits) as $digit) {
				$remainder = ($remainder * 10 + (int)$digit) % 97;
			}

		}

		return $remainder === 1;

	}

	private static function isLuhn(string $value): bool {

		$sum = 0;

		foreach(array_reverse(str_split($value)) as $position => $digit) {

			$digit = (int)$digit;

			if($position % 2 === 1) {
				$digit *= 2;
				if($digit > 9) {
					$digit -= 9;
				}
			}

			$sum += $digit;

		}

		return $sum % 10 === 0;

	}

}
?>
