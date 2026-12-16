<?php
namespace structure;

class DemoLib {

	use \Notifiable;

	const DATABASE = 'demo_ouvretaferme';
	const DATABASE_STRUCTURE_1 = 'demo_structure_1';

	const USER = 1;

	// Le mot de passe de tous les comptes de la démonstration, que l'archive de la copie publique vérifie ligne à ligne.
	const PASSWORD = '123456';

	// Un SIRET sans structure derrière lui, que l'archive de la copie publique laisse passer.
	const SIRET = '00000000100010';

	const COPY_STRUCTURE = 7;

	const COPY_PACKAGE_EXCLUDE = [
		'dev', 'session', 'storage', 'mail', 'quotation',
		'analyze', 'shop', 'website', 'api', 'amap', 'aggregate', 'learning', 'training', 'block', 'security',
		// Une tâche de la file est un geste à exécuter, pas une donnée à recopier : dupliquée vers
		// la copie, elle serait rejouée par le runner au nom de la structure de démonstration.
		'queue',
		// Les photos d'un ticket de balance portent en tête le nom et l'adresse de la structure d'origine.
		'external',
		// Les notes de la structure copiée sont écrites pour ses seuls membres, souvent pour ses seuls
		// administrateurs : la démonstration les montrerait à tout visiteur.
		'note',
		// Les statistiques du parc et l'instantané des structures comptables décrivent toutes les structures, pas celle qu'on copie.
		'admin',
		// Les fiches d'un réseau nomment des personnes et des fermes hors de la structure copiée.
		'network',
		// Les journaux des appels à la plateforme agréée et des connexions bancaires gardent les requêtes, les réponses
		// et l'identifiant de chaque compte chez le prestataire, et les compteurs de l'administration décrivent le parc,
		// pas la structure copiée. Écartés par leur package, comme l'export d'une copie les écarte
		// (`\portability\ExportLib::OUT`), ils ne partent pas quand les observateurs qui font vider les journaux manquent
		// à un `main/package.c.php` déployé.
		'data',
	];

	const COPY_MODULE_EXCLUDE = [
		// L'annuaire et les catalogues des sites suivent le package `website`, que la copie écarte aussi.
		'reference\WebsiteDesign',
		'reference\WebsiteDomain',
		'reference\WebsiteTemplate',
		// La copie ne duplique pas les fichiers : un hash recopié désigne la pièce de la structure
		// d'origine sur le disque commun, et l'ouvrirait à tout visiteur de la démonstration.
		// Les documents de l'exercice se régénèrent à la demande.
		'financialYear\Document',
		'financialYear\Pdf',
		'financialYear\PdfContent',
		'invoicing\PdfContent',
		// Sans colonne `structure`, la table se recopierait entière : les hash des fichiers de toutes
		// les structures. Une image de la démonstration se sert depuis le disque sans sa ligne, et
		// un envoi la recrée (`MediaLib::addMedia()`).
		'media\Media',
		// Les modèles 3D téléversés à la place d'un bâtiment ou comme élément d'une rangée, pour la même raison que les documents :
		// leur hash ouvrirait le fichier de la structure d'origine. L'élément n'a rien d'autre à montrer que ce modèle
		'map\DecorUpload',
		// Leur file de modération les suit : une ligne y nomme un envoi, que la copie n'emporte pas.
		'reference\MapDecorUpload',
		'map\DecorObject',
		'company\AccountingHelp',
		// Sans colonne `structure`, le dictionnaire des articles se recopierait entier : les SIREN, les
		// vendeurs et les libellés reçus par tout le parc.
		'company\DictionaryItem',
		// Les choix d'une structure sur les natures et leur historique suivent le dictionnaire, que la copie
		// ne prend pas : la démonstration repart des propositions du parc, comme une structure qui n'a
		// encore rien retenu.
		'company\DictionaryItemHistory',
		'company\DictionaryItemStructure',
		'company\NatureAccount',
		'help\File',
		'help\Message',
		'help\Year',
		// Les lignes d'un serveur disent ce qu'il a joué : recopiées, elles feraient dire jouée sur la
		// démonstration une migration qu'elle n'a jamais reçue.
		'migration\History',
		// Sans colonne `structure`, les candidatures à la bêta AMAP se recopieraient entières : les AMAP
		// et les outils de tous les candidats.
		'structure\BetaAmap',
		// Les réponses au questionnaire des producteurs n'ont pas de colonne `structure` et la démonstration ne le pose pas
		'structure\ProducerSurvey',
		'structure\Affiliation',
		'structure\Invite',
		'structure\Tip',
		'notification\Notification',
		'invoicing\Event',
		'invoicing\OutgoingEvent',
		'invoicing\Invoicing',
		'invoicing\Pdf',
		'invoicing\Line',
		// Une part relie deux lignes de facture, que la copie écarte
		'invoicing\LineShare',
		// Une trace de déduction désigne sa facture reçue, que la copie écarte
		'vat\DeclarationPurchase',
		'communication\DiscordAccess',
		'communication\DiscordInvitation',
		'communication\Note',
		'communication\NoteRecipient',
		'communication\WebinaireSubscription',
		'preaccounting\Suggestion',
		'securing\Log',
		'securing\Signature',
		// Le dernier maillon de chaque chaîne de signature suit les signatures, que la copie écarte
		'securing\SignatureTail',
		'series\Comment',
		'series\History',
		// Le plan de composition ne se copie pas, et c'est sa forme qui l'interdit : quatre de ses
		// cinq tables n'ont pas de colonne `structure`, elles pendent au plan. La copie ne sait
		// reprendre qu'une table qui porte sa structure, donc elle emporterait le plan sans ses
		// formules — une coquille vide pour la ferme école comme pour la démonstration. Le jour où
		// ces écrans valent d'être montrés, c'est la copie qui apprendra à descendre une chaîne,
		// pas le schéma qui dénormalisera pour elle.
		'toolbox\CompositionPlan',
		'toolbox\CompositionFormula',
		'toolbox\CompositionWeek',
		'toolbox\CompositionLine',
		'toolbox\CompositionSpecies',
		// Le référentiel du calculateur des besoins en fertilisation est commun à toutes les
		// structures, sans colonne `structure` : le copier le doublerait pour tout le monde.
		'reference\ToolboxFertilizationCrop',
		'reference\ToolboxFertilizationMaterial',
		'reference\ToolboxFertilizationSource',
		'reference\ToolboxFertilizationYield',
		// Ce que le planning dit dû est un état que chaque source recalcule, et dont chaque ligne
		// désigne un élément de la source par son identifiant dans la structure d'origine.
		'planning\Due',
		'planning\Reminder',
		'user\AdminLog',
		// Sans colonne `structure`, les bannissements se recopieraient entiers : l'adresse IP, le motif et
		// l'administrateur de chaque compte banni du parc.
		'user\Ban',
		'user\Challenge',
		'user\LoginAttempt',
		'user\LoginLink',
		'user\Log',
		'user\Tos',
		'user\UserAuto',
		'user\UserAuth',
		// Un avatar, sa demande et ses modèles téléversés appartiennent à une personne, sans colonne
		// `structure` : la copie les prendrait tous, avec l'empreinte des photos de profil mises de côté
		'user\UserAvatar',
		'user\UserAvatarRequest',
		'user\UserAvatarUpload'
	];

	/**
	 * Les modules de la base commune que la copie prend entiers, toutes structures confondues : sans
	 * colonne `structure`, rien ne borne leur `INSERT ... SELECT` dans la recopie. Ce sont des
	 * référentiels communs, ou des tables que l'anonymisation réduit ensuite. Une table sans colonne
	 * `structure` qui n'est ni ici ni écartée est refusée par la sentinelle de la recopie, dans le
	 * package du bac à sable : elle partirait entière dans une démonstration publique sans que
	 * personne l'ait décidé.
	 */
	const COPY_MODULE_WHOLE = [
		'company\AmortizationDuration',
		'company\GenericAccount',
		'company\JournalCode',
		'company\Plan',
		'reference\Plant',
		'reference\PlantCriterion',
		'reference\PlantFamily',
		'reference\PlantPathogen',
		'reference\PlantTag',
		'reference\PlantVariety',
		'reference\PlantVarietyName',
		'reference\Phyto',
		'reference\PhytoUsage',
		'reference\WorkAction',
		'reference\WorkCategory',
		'user\Country',
		// L'anonymisation de la recopie ne garde ensuite que les membres et les clients qui ont un compte
		'user\User',
	];

	/**
	 * Les modules que l'anonymisation vide (`\data\AnonymizeLib::getModulesTruncate()`) et que la
	 * démonstration copie quand même, chacun avec sa raison. Tout autre module vidé ne part pas.
	 */
	const COPY_MODULE_SHOW = [
		'map\Relief' => 'altitudes publiques de l\'IGN autour des zones, sans lesquelles la scène 3D est plate ; elles situent la structure, comme la position des parcelles que la démonstration montre aussi (décidé le 2026-11-14)',
	];

	const COPY_PROPERTY_EXCLUDE = [
		'bank\BankAccount' => ['bankId', 'accountId', 'enableBankingSessionId', 'enableBankingAccountId', 'enableBankingIban', 'aspspName', 'aspspCountry', 'enableBankingAccessValidUntil', 'enableBankingConnectedAt', 'enableBankingImportFrom', 'enableBankingBalance', 'enableBankingBalanceType'],
		'asset\Asset' => ['description'],
		'thirdParty\ThirdParty' => ['name', 'legalName', 'siren', 'vatNumber', 'country', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'contactName', 'contactEmail', 'contactPhone'],
		'bank\Cashflow' => ['memo', 'name', 'thirdPartyIban'],
		'bank\Import' => ['ofx', 'hash', 'raw'],
		'journal\Operation' => ['document', 'description'],
		'map\Configuration' => ['sceneToken'],
		'user\User' => ['phone', 'birthDate', 'sex', 'vignette', 'siret', 'legalName', 'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'invoiceStreet1', 'invoiceStreet2', 'invoicePostcode', 'invoiceCity'],
		'series\Repeat' => ['description'],
		'series\Series' => ['comment'],
		// Le justificatif garde ses valeurs lues et perd son fichier, comme un fichier effacé
		'proof\File' => ['hash'],
		// Le bâtiment copié montre sa composition : l'envoi qu'il désignait ne se copie pas
		'map\DecorBuilding' => ['upload']
	];

	/**
	 * Les colonnes non nullables de la comptabilité que la copie ne peut pas mettre à NULL et remplace
	 * par l'identifiant de la ligne.
	 */
	const COPY_PROPERTY_ID = [
		'thirdParty\ThirdParty' => ['name'],
		'asset\Asset' => ['description'],
		'journal\Operation' => ['description'],
	];

	/**
	 * Vidées par le tableau vide et non par NULL : leur défaut est `[]`, et tout le code qui les relit
	 * ne tolère pas NULL (`ThirdPartyLib::updateElectronicAddresses()` fait un `array_merge()` dessus).
	 * La reconnaissance de tiers n'y perd rien : elle s'appuie sur des libellés bancaires que
	 * l'anonymisation de la recopie réécrit.
	 */
	const COPY_PROPERTY_EMPTY = [
		'thirdParty\ThirdParty' => ['electronicAddresses', 'memos', 'fingerprints', 'normalizedName'],
	];

	/**
	 * Les colonnes que la copie réécrit par leur règle d'anonymisation au lieu de les vider : un
	 * nom que l'écran ne peut pas montrer vide (décidé le 2026-11-14).
	 */
	const COPY_PROPERTY_FAKE = [
		'work\Supplier' => ['name'],
	];

	/**
	 * Les colonnes que l'anonymisation ne garde pas en clair et que la démonstration montre telles
	 * quelles, chacune avec sa raison (décidé le 2026-11-14). Toute autre colonne sous une règle autre
	 * que `KEEP` part vide : un oubli ici donne un champ vide à l'écran, jamais une donnée copiée.
	 * Un package fermé déclare les siennes dans son `Structure.o.php` (`getDemoPropertiesShow()`).
	 */
	const COPY_PROPERTY_SHOW = [
		'gallery\Photo' => [
			'hash' => 'photo de la galerie, que la démonstration affiche ; son original reste servi par le stockage',
			'title' => 'légende de la photo affichée',
		],
		'map\Decor' => [
			'coordinates' => 'position du décor, sans laquelle la carte est vide',
			'trace' => 'tracé du décor, sans lequel la carte est vide',
		],
		'map\Draw' => [
			'corner' => 'position du dessin des planches, sans laquelle la carte est vide',
		],
		'map\Plot' => [
			'coordinates' => 'position de la parcelle, sans laquelle la carte est vide',
		],
		'map\Zone' => [
			'coordinates' => 'position de la zone, sans laquelle la carte est vide',
		],
		'plant\Plant' => [
			'vignette' => 'vignette de l\'espèce, affichée dans toute la production',
		],
		'product\Product' => [
			'description' => 'description du produit, lue dans le catalogue et la boutique',
			'vignette' => 'vignette du produit, affichée dans les ventes',
		],
		'product\Stock' => [
			'comment' => 'commentaire de stock, lu sur l\'écran des stocks',
		],
		'sequence\Sequence' => [
			'description' => 'texte de l\'itinéraire technique, qui est ce que la bibliothèque donne à lire ; les images qu\'il cite restent servies par le stockage',
		],
		'structure\ConfigurationHistory' => [
			// La colonne est un json libre, que l'anonymisation vide faute de savoir ce qu'un réglage y rangera : elle ne
			// se montre que parce que les réglages historisés forment la liste fermée de COPY_HISTORY_FIELD_SHOW
			'value' => 'valeur datée d\'un réglage de COPY_HISTORY_FIELD_SHOW, que la comptabilité relit période par période',
		],
		'structure\Structure' => [
			'banner' => 'bannière de la structure, affichée en tête de ses pages',
		],
		'structure\System' => [
			'place' => 'lieu de production, affiché avec la carte',
			'placeCity' => 'commune du lieu de production, affichée avec la carte',
			'placeEpci' => 'intercommunalité du lieu de production, lue par les référentiels locaux',
			'placeLngLat' => 'position du lieu de production, qui centre la carte',
		],
		'work\Tool' => [
			'comment' => 'commentaire du matériel, lu sur sa fiche',
			'vignette' => 'vignette du matériel, affichée dans les interventions',
		],
	];

	/**
	 * Les réglages que le code inscrit dans `structure\ConfigurationHistory`, chacun avec ce que sa valeur porte.
	 * La démonstration montre cette valeur à tout visiteur : un réglage neuf s'ajoute ici une fois sa valeur jugée
	 * montrable, sans quoi `DemoHistoryFieldSentinel.t.php` refuse qu'il s'historise. Les lignes `hasVatAccounting`, que
	 * plus rien n'écrit, portent un booléen elles aussi.
	 */
	const COPY_HISTORY_FIELD_SHOW = [
		'hasVat' => 'assujettissement à la TVA, un booléen',
		'vatChargeability' => 'exigibilité de la TVA, une valeur de l\'enum de structure\Configuration',
	];

	/**
	 * Les prénoms dont la démonstration et les fermes école tirent leurs personnes.
	 *
	 * La constante et non le tableau tiré au sort de `getFirstName()` : une ferme école doit rendre
	 * la même équipe à chaque rejeu, et un `shuffle()` la renommerait à chaque passage.
	 */
	const FIRST_NAMES = [
		"Alma", "Louise", "Emma", "Jeanne", "Anna", "Adèle", "Rose", "Gabrielle", "Chloé", "Jade", "Élise", "Cerise", "Juliette", "Julie", "Ariane", "Sandrine", "Lola", "Léna", "Éléonore", "Karine",
		"Gabriel", "Adam", "Raphaël", "Louis", "Mohamed", "Arthur", "Isaac", "Noah", "Gaspard", "Léon", "Roméo", "Simon", "Samuel", "Victor", "Pierre", "Franck", "Justin", "Emmanuel", "Gustave", "Thomas", "William"
	];

	private static ?array $names = NULL;

	/**
	 * La recopie de la nuit a-t-elle fini dans `$database` ? La recopie, qui vit dans le package du bac à sable,
	 * absent de la version publique, ferme la structure de démonstration avant de démonter la base, la recopie
	 * fermée, et ne la rouvre qu'en dernier geste : une table absente, une ligne absente ou fermée disent une base
	 * démontée, à moitié copiée ou pas encore anonymisée, et une base absente un poste sans démonstration.
	 *
	 * Le modèle lit la base commune du processus, qui n'est celle de la démonstration que pendant la recopie :
	 * la lecture est redirigée vers `$database`.
	 */
	public static function isRebuilt(string $database): bool {

		if(
			\data\SchemaLib::hasDatabase($database) === FALSE or
			\data\SchemaLib::hasTable($database, Structure::model()->getTable()) === FALSE
		) {
			return FALSE;
		}

		$redirected = \ModuleModel::getRedirectedModules();
		\ModuleModel::redirectModules(['structure\\Structure' => $database] + $redirected);

		try {
			$eStructure = Structure::model()
				->select('status')
				->whereId(Structure::DEMO)
				->get();
		} finally {
			\ModuleModel::redirectModules($redirected);
		}

		return ($eStructure->notEmpty() and $eStructure['status'] === Structure::ACTIVE);

	}

	/**
	 * Porte tous les packages sur la base de la démonstration. Un modèle garde le nom de la base qu'il a lue une
	 * première fois (`ModuleModel::getDatabase()`) : sans l'oublier, comme `StructureLib::connectDatabase()` après
	 * ses rattachements, une lecture faite avant la bascule, celle des comptes de la structure copiée par la
	 * recopie ou le verrou de `MigrateLib::live()`, enverrait la fermeture de la démonstration et la suite sur
	 * la production.
	 */
	public static function activate(): void {

		StructureLib::setCommonDatabase(self::DATABASE);

		\ModuleModel::resetDatabases();

	}

	/**
	 * La règle que la copie applique à chaque propriété d'un module qu'elle ne laisse pas partir telle
	 * quelle, sous la forme de `\data\AnonymizeLib::getRules()` : `$rules` sont celles du module,
	 * `$propertiesShow` ses propriétés montrées, `$propertiesExclude` celles que la démonstration
	 * écarte quelle que soit leur règle. Une propriété écartée part vide, comme une propriété sous
	 * une règle autre que `KEEP` : NULL si le schéma l'accepte, sinon la valeur vide de son type.
	 */
	public static function getCopyRules(\ModuleModel $m, array $rules, array $propertiesShow, array $propertiesExclude): array {

		$module = $m->getModule();
		$rulesCopy = [];

		foreach($m->getProperties() as $property) {

			$rule = $rules[$property] ?? [\data\AnonymizeSetting::KEEP];

			if(in_array($property, $propertiesExclude)) {
				$rulesCopy[$property] = [\data\AnonymizeSetting::CLEAR, 'écartée de la démonstration'];
				continue;
			}

			if(
				$rule[0] === \data\AnonymizeSetting::KEEP or
				array_key_exists($property, $propertiesShow)
			) {
				continue;
			}

			$keepsRule = (
				in_array($rule[0], [\data\AnonymizeSetting::ACCOUNT, \data\AnonymizeSetting::REFERENCE]) or
				in_array($property, self::COPY_PROPERTY_FAKE[$module] ?? [])
			);

			if($keepsRule) {
				$rulesCopy[$property] = $rule;
			} else {
				$rulesCopy[$property] = [\data\AnonymizeSetting::CLEAR, $rule[1]];
			}

		}

		return $rulesCopy;

	}

	/**
	 * Une trace json que l'écran relit, réduite à sa forme (décidé le 2026-11-14) : un objet garde ses
	 * clés, une liste son nombre d'éléments, une date sa valeur, et un entier rangé sous une clé de
	 * `$keysCount` la sienne. Toute autre chaîne devient vide, tout autre nombre zéro : un libellé,
	 * un montant ou un identifiant pris au relevé ne se distingue d'un compte que par sa clé. Une clé
	 * qui n'est pas un nom (un identifiant de mouvement) cède sa place à un rang.
	 */
	public static function getJsonShape(mixed $value, array $keysCount, int|string|null $key = NULL): mixed {

		if(is_array($value)) {

			$shape = [];
			$position = 0;

			foreach($value as $keyValue => $valueItem) {

				$keyKept = (is_string($keyValue) and preg_match('/^[a-z][a-zA-Z]*$/', $keyValue) === 1);
				$shape[$keyKept ? $keyValue : $position] = self::getJsonShape($valueItem, $keysCount, $keyKept ? $keyValue : $key);
				$position++;

			}

			return $shape;

		} else if(is_string($value)) {
			return (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}( [0-9]{2}:[0-9]{2}:[0-9]{2})?$/', $value) === 1) ? $value : '';
		} else if(is_int($value)) {
			return in_array($key, $keysCount, TRUE) ? $value : 0;
		} else if(is_float($value)) {
			return 0.0;
		} else {
			return $value;
		}

	}

	public static function getModules(): array {

		$modules = [];

		foreach(\Package::getList() as $package => $app) {

			$directory = LIME_DIRECTORY.'/'.$app.'/'.$package.'/module/';

			foreach(glob($directory.'*.m.php') as $path) {

				$module = $package.'\\'.substr($path, strlen($directory), -6);

				$m = new \ReflectionClass($module.'Model')->newInstance();

				$modules[$module] = $m;

			}

		}

		return $modules;

	}

	/**
	 * Le module part-il dans la démonstration ? La seule question, posée aussi au module que vise
	 * une référence.
	 *
	 * Un module que l'anonymisation vide ne part pas, sauf ceux de `COPY_MODULE_SHOW`, ni un module
	 * dont un secret est non nullable : la valeur vide qu'il recevrait serait un secret connu de tous.
	 */
	public static function canCopyModule(\ModuleModel $m): bool {

		$module = $m->getModule();

		if(
			in_array($m->getPackage(), self::COPY_PACKAGE_EXCLUDE) or
			in_array($module, self::getModulesExclude())
		) {
			return FALSE;
		}

		if(
			array_key_exists($module, \data\AnonymizeLib::getModulesTruncate()) and
			array_key_exists($module, self::COPY_MODULE_SHOW) === FALSE
		) {
			return FALSE;
		}

		return (self::getPropertiesSecretRequired($m) === []);

	}

	/**
	 * Les colonnes `SECRET` non nullables d'un module, qui suffisent à l'écarter de la copie.
	 *
	 * @return string[]
	 */
	public static function getPropertiesSecretRequired(\ModuleModel $m): array {

		$properties = [];

		foreach(\data\AnonymizeLib::getRules()[$m->getModule()] ?? [] as $property => $rule) {

			if(
				$rule[0] === \data\AnonymizeSetting::SECRET and
				$m->hasProperty($property) and
				$m->isPropertyNull($property) === FALSE
			) {
				$properties[] = $property;
			}

		}

		return $properties;

	}

	/**
	 * Les listes de la copie : celles de ce fichier, et celles que chaque package fermé déclare dans
	 * son `Structure.o.php`, absent de la version publique, qui ne peut pas nommer ses modules.
	 */
	public static function getModulesExclude(): array {
		return array_merge(self::COPY_MODULE_EXCLUDE, ...self::notify('getDemoModulesExclude'));
	}

	public static function getModulesWhole(): array {
		return array_merge(self::COPY_MODULE_WHOLE, ...self::notify('getDemoModulesWhole'));
	}

	public static function getPropertiesExclude(): array {
		return self::mergeProperties(self::COPY_PROPERTY_EXCLUDE, self::notify('getDemoPropertiesExclude'));
	}

	/**
	 * @return array<string, array<string, string>> par module, la raison de chaque propriété montrée
	 */
	public static function getPropertiesShow(): array {
		return self::mergeProperties(self::COPY_PROPERTY_SHOW, self::notify('getDemoPropertiesShow'));
	}

	/**
	 * Les déclarations se cumulent par module : un `array_merge()` des listes entières laisserait
	 * celle d'un observateur remplacer celle de ce fichier pour le module qu'ils nomment tous deux.
	 */
	private static function mergeProperties(array $properties, array $declarations): array {

		foreach($declarations as $declaration) {

			foreach($declaration as $module => $propertiesModule) {
				$properties[$module] = array_merge($properties[$module] ?? [], $propertiesModule);
			}

		}

		return $properties;

	}

	public static function getLastName(): string {
		return substr('ABCDEFGHIJKLMNOPQRSTUVWXYZ', mt_rand(0, 25), 1).'.';
	}

	public static function getFirstName(int $position): string {

		if(self::$names === NULL) {

			self::$names = self::FIRST_NAMES;

			shuffle(self::$names);

		}

		return self::$names[$position % count(self::$names)];

	}

	public static function getElectronicAddressSiren(int $structureId): string {

		return match($structureId) {
			Structure::DEMO => '315143296_4945',
		};

	}

}
?>
