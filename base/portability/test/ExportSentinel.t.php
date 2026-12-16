<?php
namespace portability;

/**
 * Qu'emporte une copie, et qui peut la déclencher ?
 *
 * Le contrat qu'un lecteur de `base/portability` ne peut pas rappeler à celui qui ajoutera une table ailleurs, des
 * mois plus tard : une copie quitte la production pour un serveur ouvert. Un
 * module commun n'y part donc que nommé dans `ExportLib::COMMON` ou dans le `lib/Portability.o.php` de son package,
 * et tout module du dépôt porte un rang et un seul. Une table neuve de la base commune reste rouge ici tant que
 * son auteur ne l'a pas rangée.
 *
 * L'inventaire est celui des modules (`ExportLib::getModules()`), de leurs propriétés et des règles de
 * l'anonymisation (`\data\AnonymizeLib`), comparé aux déclarations de `ExportLib` et des observateurs. Le code
 * fait foi : un module apparu se range, une déclaration qui ne désigne plus rien se retire.
 *
 * Second inventaire, celui des appels à `ExportLib::export()` hors des tests, dans les fichiers que la copie
 * publique emporte : une copie fait sortir une structure de son installation, et aucune route ne doit la rendre
 * à qui la demande. Chaque appelant se déclare donc ici, par fichier et par fonction, avec ce qu'il fait de
 * l'envoi. Un appel écrit hors de toute fonction nommée, dans la closure d'une route par exemple, est refusé,
 * déclaré ou non : une déclaration à ce nom couvrirait toutes les closures du fichier. Les appels à
 * `ExportLib::exportPortability()`, qui rend une structure à son propriétaire, se déclarent à part : une
 * déclaration ne vaut que pour l'entrée qu'elle nomme, et un appelant ne peut pas changer d'entrée sans changer
 * de liste. Les appelants des fichiers privés (`MainSetting::isExportPrivate()`) se déclarent dans un test
 * privé, qui reprend `findCallers()`, parce que leurs raisons décrivent ce que la copie publique n'emporte pas.
 *
 * Troisième inventaire, celui des colonnes des modules emportés dont le modèle ne dit pas ce qu'elles portent :
 * tout `json`, tout `int32`, tout `int64`. L'import renumérote les lignes de la base commune et remplace les
 * comptes : un identifiant resté sans rôle désignerait, à l'arrivée, la ligne d'une autre copie. Chacune se
 * déclare donc dans `ExportLib::PROPERTIES` ou dans l'observateur de son package, et un renvoi vers une autre
 * structure ou vers un module qui ne part pas doit pouvoir partir vide. Un identifiant dont le module se lit
 * ligne par ligne (`ROLE_POLYMORPHIC`) a sa table dans `ExportLib::POLYMORPHIC`, qui ne nomme que des modules
 * emportés ou de référentiel, et celle des notes couvre chaque type qu'un package apporte.
 *
 * Quatrième inventaire, celui des types de colonnes des modules emportés : chacun a sa lecture dans
 * `ExportLib::getExpression()`, sans quoi l'export s'arrête sur la première structure qui porte la colonne.
 *
 * Ce qu'elle ne voit pas : un appel écrit `self::export(` ou `self::exportPortability(`, sous un alias de classe ou par une classe en
 * variable ; deux appels de la même fonction, closures qu'elle écrit comprises, qui ne font qu'une déclaration ;
 * une fonction nommée écrite ailleurs que dans un Lib, dans une page par exemple, qui se déclare comme une autre ;
 * une donnée d'une autre structure logée dans une colonne d'un module emporté (un identifiant brut,
 * un `json`), que les rôles des colonnes déclarent sans que rien relise leur contenu : la forme d'un `json`
 * (liste, clés, identifiant niché) n'est dite que par sa raison, un `json` déclaré `ROLE_VALUE` peut porter un
 * identifiant, et une colonne de texte qui en porte un n'entre dans aucun inventaire ; les valeurs de type d'une
 * colonne polymorphe autre que celle des notes, dont rien ne dit ici la liste, et la justesse des modules
 * qu'une table donne à un type ; un entier déclaré `ROLE_VALUE` qui serait un identifiant, et les entiers plus courts
 * (`int8`, `int16`, `int24`), qui ne se déclarent pas ; un rôle déclaré deux fois, par `ExportLib` et par un
 * observateur, dont le premier l'emporte ; un tableau d'identifiants lu dans `SchoolLib`, dont le module visé
 * n'est pas relu ici ; une colonne sensible que l'anonymisation n'a pas rangée
 * `SECRET` ou `FAKE_HASH` ; une table neuve d'une base de structure, qui part par dérivation sans que personne
 * l'ait rangée ; un module déclaré deux fois au même rang, par `ExportLib` et par un observateur, ou déclaré
 * par l'observateur d'un autre package que le sien.
 *
 * Lancement : dev/test package=portability file=ExportSentinel
 */
class ExportSentinelTest extends \dev\SentinelTest {

	// Le nom de la classe seul : un appel s'écrit aussi avec une espace avant sa parenthèse, que les jetons ignorent.
	const CALL = 'ExportLib';

	const PACKAGE_DIRECTORY = 'base/portability/';

	/**
	 * Les appels à `ExportLib::export()` hors des tests, dans un fichier publié, `'<fichier>:<fonction>' => '<ce qu'il
	 * fait de l'envoi>'`.
	 */
	const CALLERS = [];

	/**
	 * Les appels à `ExportLib::exportPortability()` hors des tests, dans un fichier publié, sous la même forme que
	 * `CALLERS`.
	 */
	const CALLERS_PORTABILITY = [
		'base/portability/lib/Request.l.php:build' => 'dans la tâche de la file, la structure part à son propriétaire, relu dans l\'instantané ; les parts s\'écrivent en SQL dans un dossier d\'essai hors de tout vhost, réservé au compte de la tâche et au groupe du serveur web, puis l\'archive ne se sert qu\'au propriétaire connecté pendant sept jours (portability/RequestBuild)',
	];

	// Chaque entrée de l'export, par le nom de sa méthode en minuscules, et l'inventaire où se déclarent ses appelants.
	const ENTRIES = [
		'export' => 'caller',
		'exportportability' => 'callerPortability',
	];

	// Les noms que `findCallers()` donne à un appel qui n'est dans aucune fonction nommée.
	const UNNAMED = ['{closure}', '{hors fonction}'];

	const HELP = 'le ranger dans ExportLib (COMMON, CHILD, REFERENCE ou OUT, base/portability/lib/Export.l.php), ou dans le lib/Portability.o.php de son package s\'il est fermé';

	private array $modules = [];

	private array $declarations = [];

	/** @var array<string, array<string, string>> les rangs de chaque module */
	private array $ranks = [];

	/** @var array<string, string> le rang de chaque module, `RANK_OUT` pour un module mal rangé, que `testEveryModuleHasOneRank` nomme */
	private array $rank = [];

	/** @var array<string, array<string, array{string, ?string, string}>> les rôles déclarés */
	private array $properties = [];

	/** @var string[] les appels hors de toute fonction nommée, `<fichier>:<ligne>` */
	private array $unnamed = [];

	public function init() {

		$this->modules = ExportLib::getModules();
		$this->declarations = ExportLib::getDeclarations();

		foreach($this->modules as $module => $m) {

			$this->ranks[$module] = ExportLib::getRanks($m, $this->declarations);
			$this->rank[$module] = (count($this->ranks[$module]) === 1) ? array_key_first($this->ranks[$module]) : ExportLib::RANK_OUT;

		}

		$this->properties = ExportLib::getPropertiesDeclarations();

		foreach($this->getPhpTokens([self::CALL]) as $file => $tokens) {

			if(str_contains($file, '/test/') or \main\MainSetting::isExportPrivate($file)) {
				continue;
			}

			foreach(self::ENTRIES as $entry => $kind) {

				foreach(self::findCallers($tokens, str_starts_with($file, self::PACKAGE_DIRECTORY), $entry) as $function => $line) {
					// Un appelant sans nom ne se déclare pas : seul `testCallerIsNamed` en parle, par le geste qui le ferme.
					if(self::isNamed($function)) {
						$this->addFoundKey($kind, $file, $function, $line);
					} else {
						$this->unnamed[] = $file.':'.$line;
					}
				}

			}

		}

	}

	public function testEveryModuleHasOneRank(): void {

		$missing = [];
		$several = [];

		foreach($this->ranks as $module => $ranks) {

			if($ranks === []) {
				$missing[] = $module;
			} else if(count($ranks) > 1) {
				$several[] = $module.' ('.implode(', ', array_keys($ranks)).')';
			}

		}

		$this->assertEquals([], $missing, 'module de la base commune sans rang dans une copie, '.self::HELP.' ; dans le doute, OUT : '.implode(', ', $missing));
		$this->assertEquals([], $several, 'module à plusieurs rangs dans une copie, n\'en garder qu\'un ; un module que l\'anonymisation vide, ou dont un secret ou un hash de fichier est non nullable, est écarté d\'office et ne se déclare pas emporté : '.implode(', ', $several));

	}

	/**
	 * Un package de `OUT` dont la copie publiée retire les modules, avec le package entier (`build`) ou avec son seul
	 * dossier `module/` (`internal/data/module/`), ne s'y juge pas : il se juge dans le dépôt de l'équipe. Le package
	 * retiré de la liste des packages n'a plus d'application où se résoudre, et c'est lui qui manque entier.
	 */
	private static function isOutRemovedByExport(string $package): bool {

		if(\Package::exists($package)) {
			return \dev\SentinelLib::isRemovedByExport(\Package::getApp($package).'/'.$package.'/module/');
		} else {
			return \dev\SentinelLib::isExport();
		}

	}

	/**
	 * Une déclaration désigne un module du dépôt, ou pour `OUT` un package qui en porte, et dit pourquoi.
	 */
	public function testDeclarationStillNamesSomething(): void {

		$packages = [];

		foreach($this->modules as $m) {
			$packages[$m->getPackage()] = TRUE;
		}

		$stale = [];
		$redundant = [];
		$empty = [];

		foreach($this->declarations as $rank => $declaration) {

			foreach($declaration as $key => $value) {

				if(($rank === ExportLib::RANK_CHILD) ? (is_array($value) === FALSE or count($value) !== 2 or $value[1] === '') : ($value === '')) {
					$empty[] = $key;
				}

				if(str_contains($key, '\\')) {

					if(isset($this->modules[$key]) === FALSE) {
						$stale[] = $key;
					} else if($rank === ExportLib::RANK_OUT and array_key_exists($this->modules[$key]->getPackage(), $declaration)) {
						$redundant[] = $key;
					}

				} else if($rank !== ExportLib::RANK_OUT) {
					$stale[] = $key;
				} else if(isset($packages[$key]) === FALSE and self::isOutRemovedByExport($key) === FALSE) {
					$stale[] = $key;
				}

			}

		}

		$this->assertEquals([], $stale, 'rang déclaré pour un module qui n\'existe plus, ou pour un package hors de OUT ou sans module : retirer la déclaration : '.implode(', ', $stale));
		$this->assertEquals([], $redundant, 'module déclaré OUT alors que son package entier l\'est déjà, retirer la déclaration du module : '.implode(', ', $redundant));
		$this->assertEquals([], $empty, 'rang déclaré sans raison, écrire ce qui le justifie ; CHILD se déclare [propriété qui vise le parent, raison] : '.implode(', ', $empty));

	}

	/**
	 * Un module commun emporté est borné par sa colonne `structure`, seule condition de sa lecture.
	 */
	public function testCommonIsBoundByStructure(): void {

		$found = [];

		foreach($this->declarations[ExportLib::RANK_COMMON] as $module => $reason) {

			if(isset($this->modules[$module]) === FALSE) {
				continue;
			}

			$m = $this->modules[$module];

			if(
				ExportLib::isStructureModule($m) or
				$m->hasProperty('structure') === FALSE or
				$m->getPropertyToModule('structure') !== 'structure\Structure'
			) {
				$found[] = $module;
			}

		}

		$this->assertEquals([], $found, 'module déclaré emporté sans colonne `structure` vers structure\Structure, ou logé dans une base de structure : ses lignes ne se bornent pas. Un module commun se déclare CHILD par la propriété qui vise son parent, ou OUT ; un module d\'une base de structure ne se déclare pas emporté, il part par dérivation ou s\'écarte dans STRUCTURE_OUT : '.implode(', ', $found));

	}

	public function testChildFollowsCarriedParent(): void {

		$found = [];

		foreach($this->declarations[ExportLib::RANK_CHILD] as $module => $declaration) {

			if(isset($this->modules[$module]) === FALSE or is_array($declaration) === FALSE) {
				continue;
			}

			$property = $declaration[0];

			$m = $this->modules[$module];
			$parent = $m->hasProperty($property) ? $m->getPropertyToModule($property) : NULL;

			$ranksParent = ($parent === NULL) ? [] : array_keys($this->ranks[$parent] ?? []);

			if(
				$m->hasProperty('structure') or
				ExportLib::isStructureModule($m) or
				array_intersect($ranksParent, [ExportLib::RANK_COMMON, ExportLib::RANK_CHILD]) === []
			) {
				$found[] = $module.' ('.$property.')';
			}

		}

		$this->assertEquals([], $found, 'module déclaré CHILD dont la propriété ne vise pas un module commun emporté, ou qui porte lui-même `structure` : nommer la propriété qui vise son parent, ou le déclarer COMMON ou OUT ; un module d\'une base de structure ne se déclare pas emporté, il part par dérivation ou s\'écarte dans STRUCTURE_OUT : '.implode(', ', $found));

	}

	/**
	 * Un référentiel n'a pas de ligne par structure : un module qui porte `structure` et dont seules certaines
	 * lignes sont communes se déclare COMMON, ses lignes sans structure ne partant pas.
	 */
	public function testReferenceHasNoStructure(): void {

		$found = [];

		foreach($this->declarations[ExportLib::RANK_REFERENCE] as $module => $reason) {

			if(isset($this->modules[$module]) and ($this->modules[$module]->hasProperty('structure') or ExportLib::isStructureModule($this->modules[$module]))) {
				$found[] = $module;
			}

		}

		$this->assertEquals([], $found, 'module déclaré REFERENCE qui porte une colonne `structure` ou vit dans une base de structure : ses identifiants resteraient ceux d\'une structure de la production, le déclarer COMMON ou OUT s\'il est commun, retirer sa déclaration ou l\'écarter dans STRUCTURE_OUT s\'il vit dans une base de structure : '.implode(', ', $found));

	}

	/**
	 * `STRUCTURE_OUT` ne nomme que des modules d'une base de structure, `OUT` que des modules communs.
	 */
	public function testOutConstantsNameTheirBase(): void {

		$found = [];

		foreach(ExportLib::STRUCTURE_OUT as $module => $reason) {

			if(isset($this->modules[$module]) and ExportLib::isStructureModule($this->modules[$module]) === FALSE) {
				$found[] = $module.' (à déplacer dans OUT)';
			}

		}

		foreach(ExportLib::OUT as $module => $reason) {

			if(isset($this->modules[$module]) and ExportLib::isStructureModule($this->modules[$module])) {
				$found[] = $module.' (à déplacer dans STRUCTURE_OUT)';
			}

		}

		$this->assertEquals([], $found, 'module écarté déclaré du mauvais côté dans ExportLib : '.implode(', ', $found));

	}

	/**
	 * Un module que l'anonymisation vide ne part pas, dans aucune des deux bases : ce qu'une copie des
	 * sauvegardes refuse de montrer à un membre de l'équipe ne part pas vers un serveur ouvert.
	 */
	public function testTruncatedModuleIsOut(): void {

		$found = [];

		foreach(\data\AnonymizeLib::getModulesTruncate() as $module => $rule) {

			if(isset($this->ranks[$module]) and array_keys($this->ranks[$module]) !== [ExportLib::RANK_OUT]) {
				$found[] = $module.' ('.implode(', ', array_keys($this->ranks[$module])).')';
			}

		}

		$this->assertEquals([], $found, 'module que l\'anonymisation vide (AnonymizeLib::getModulesTruncate()) et qu\'une copie emporterait : retirer sa déclaration de COMMON, CHILD ou REFERENCE : '.implode(', ', $found));

		$mLog = $this->getWitness('user\Log');
		$mProduct = $this->getWitness('product\Product');

		if($mLog !== NULL and $mProduct !== NULL) {
			$this->assertTrue(ExportLib::getDerivedOut($mLog) !== NULL, 'user\Log, que l\'anonymisation vide, est écarté sans déclaration');
			$this->assertTrue(ExportLib::getDerivedOut($mProduct) === NULL, 'product\Product, que rien n\'écarte, ne l\'est pas');
		}

	}

	/**
	 * Une colonne `SECRET` ou `FAKE_HASH` qui n'accepte pas d'être vide écarte son module, dans les deux bases.
	 */
	public function testRequiredSecretOrHashIsOut(): void {

		$found = [];

		foreach($this->modules as $module => $m) {

			$properties = ExportLib::getPropertiesEmptyRequired($m);

			if($properties !== [] and array_keys($this->ranks[$module]) !== [ExportLib::RANK_OUT]) {
				$found[] = $module.' ('.implode(', ', $properties).')';
			}

		}

		$this->assertEquals([], $found, 'module emporté par une copie dont un secret ou un hash de fichier est non nullable : retirer sa déclaration de COMMON, CHILD ou REFERENCE, ou rendre la colonne nullable : '.implode(', ', $found));

		$mPhoto = $this->getWitness('gallery\Photo');
		$mProduct = $this->getWitness('product\Product');

		if($mPhoto !== NULL and $mProduct !== NULL) {
			$this->assertEquals(['hash'], ExportLib::getPropertiesEmptyRequired($mPhoto), 'le hash non nullable d\'une photo est relevé');
			$this->assertEquals([], ExportLib::getPropertiesEmptyRequired($mProduct), 'la vignette d\'un produit, nullable, ne l\'est pas');
		}

	}

	/**
	 * La ligne de la structure et les lignes de compte ne partent pas : l'envoi n'en porte que des identifiants.
	 */
	public function testStructureAndUserStayHome(): void {

		foreach(['structure\Structure', 'user\User'] as $module) {
			$this->assertEquals([ExportLib::RANK_OUT], array_keys($this->ranks[$module]), $module.' est OUT : aucune de ses lignes ne part en copie, le garder dans ExportLib::OUT');
		}

	}

	/**
	 * Le manifeste ne dit rien d'une structure. Qu'il range chaque module une fois est tenu par `getManifest()`,
	 * qui lève sinon.
	 */
	public function testManifestHoldsOnlyRanks(): void {

		$manifest = ExportLib::getManifest();

		$this->assertEquals(
			[ExportLib::RANK_STRUCTURE, ExportLib::RANK_COMMON, ExportLib::RANK_CHILD, ExportLib::RANK_REFERENCE, ExportLib::RANK_OUT],
			array_keys($manifest),
			'le manifeste ne porte que les cinq rangs : ce qui décrit une structure n\'y entre pas'
		);

	}

	/**
	 * Toute colonne d'un type que le modèle ne décrit pas a son rôle, sans quoi `getRoles()` lève et rien ne part.
	 */
	public function testDeclaredTypeHasRole(): void {

		$found = [];

		foreach($this->getCarriedModules() as $module => $m) {

			foreach($m->getProperties() as $property) {

				if(ExportLib::getRole($m, $property, $this->properties[$module][$property] ?? NULL, $this->rank) === NULL) {
					$found[] = $module.'::'.$property.' ('.$m->getPropertyType($property).')';
				}

			}

		}

		$this->assertEquals([], $found, 'colonne `json`, `int32` ou `int64` d\'un module emporté par une copie sans rôle : lire ce qu\'elle porte et la déclarer dans ExportLib::PROPERTIES (base/portability/lib/Export.l.php), ou dans getExportProperties() du lib/Portability.o.php de son package s\'il est fermé. ROLE_JSON, ROLE_INTEGER ou ROLE_ACCOUNT si elle porte des identifiants, ROLE_VALUE sinon ; un tableau d\'identifiants que la duplication d\'une structure doit aussi décaler se déclare dans \structure\SchoolLib::PROPERTIES_JSON (base/structure/lib/School.l.php), qui vaut déclaration ici ; dans le doute, ROLE_EMPTY sur une colonne nullable : '.implode(', ', $found));

	}

	/**
	 * Une déclaration de rôle désigne une colonne d'un module emporté, dit pourquoi, et ne redit pas ce qui
	 * part déjà vide.
	 */
	public function testRoleStillNamesSomething(): void {

		$stale = [];
		$empty = [];
		$redundant = [];

		foreach($this->properties as $module => $properties) {

			foreach($properties as $property => $declaration) {

				$name = $module.'::'.$property;

				if(
					isset($this->modules[$module]) === FALSE or
					ExportLib::isCarriedRank($this->rank[$module]) === FALSE or
					$this->modules[$module]->hasProperty($property) === FALSE
				) {
					$stale[] = $name;
					continue;
				}

				if(count($declaration) !== 3 or $declaration[2] === '') {
					$empty[] = $name;
				}

				if(
					ExportLib::getRole($this->modules[$module], $property, NULL, $this->rank) === [ExportLib::ROLE_EMPTY, NULL] or
					ExportLib::getRoleFromDuplication($module, $property) !== NULL
				) {
					$redundant[] = $name;
				}

			}

		}

		$this->assertEquals([], $stale, 'rôle déclaré pour une colonne qui n\'existe plus, ou pour un module qui ne part pas en copie : retirer la déclaration : '.implode(', ', $stale));
		$this->assertEquals([], $empty, 'rôle déclaré sans raison, l\'écrire sous la forme [rôle, module visé ou NULL, raison] : '.implode(', ', $empty));
		$this->assertEquals([], $redundant, 'rôle déclaré pour une colonne qui part déjà vide (secret, hash de fichier, renvoi vers une autre structure ou vers un module qui ne part pas), ou que la duplication déclare déjà (SchoolLib::PROPERTIES_JSON, PROPERTIES_JSON_USER) : retirer la déclaration : '.implode(', ', $redundant));

	}

	/**
	 * Un rôle déclaré convient à sa colonne : son type, ce qu'il vise, et la possibilité de partir vide.
	 */
	public function testDeclaredRoleFitsProperty(): void {

		$found = [];

		foreach($this->properties as $module => $properties) {

			if(isset($this->modules[$module]) === FALSE) {
				continue;
			}

			$m = $this->modules[$module];

			foreach($properties as $property => $declaration) {

				if($m->hasProperty($property) === FALSE or count($declaration) !== 3) {
					continue;
				}

				$error = $this->getRoleError($m, $property, $declaration[0], $declaration[1]);

				if($error !== NULL) {
					$found[] = $module.'::'.$property.' ('.$error.')';
				}

			}

		}

		$this->assertEquals([], $found, 'rôle déclaré qui ne convient pas à sa colonne dans une copie, corriger la déclaration comme le dit la parenthèse : '.implode(', ', $found));

	}

	/**
	 * Un renvoi vers une autre structure ou vers un module qui ne part pas part vide, jamais avec l'identifiant
	 * de la production : la colonne doit l'accepter, sinon c'est son module qui sort.
	 */
	public function testEmptyRoleIsNullable(): void {

		$found = [];

		foreach($this->getCarriedModules() as $module => $m) {

			foreach($m->getProperties() as $property) {

				$role = ExportLib::getRole($m, $property, $this->properties[$module][$property] ?? NULL, $this->rank);

				if($role !== NULL and $role[0] === ExportLib::ROLE_EMPTY and $m->isPropertyNull($property) === FALSE) {
					$found[] = $module.'::'.$property;
				}

			}

		}

		$this->assertEquals([], $found, 'colonne non nullable d\'un module emporté par une copie qui doit partir vide (secret, hash de fichier, renvoi vers une autre structure ou vers un module qui ne part pas) : sortir son module (OUT ou STRUCTURE_OUT dans ExportLib, getExportModulesOut() dans le lib/Portability.o.php d\'un package fermé), ou rendre la colonne nullable : '.implode(', ', $found));

	}

	public function testRoleDetector(): void {

		$mTask = $this->getWitness('series\Task');
		$mUnit = $this->getWitness('product\Unit');
		$mProduct = $this->getWitness('product\Product');

		if($mTask === NULL or $mUnit === NULL or $mProduct === NULL) {
			return;
		}

		$this->assertEquals([ExportLib::ROLE_ID, NULL], ExportLib::getRole($mTask, 'id', NULL, $this->rank), 'l\'identifiant d\'une ligne est reconnu');
		$this->assertEquals([ExportLib::ROLE_STRUCTURE, NULL], ExportLib::getRole($mTask, 'structure', NULL, $this->rank), 'la colonne `structure` est reconnue');
		$this->assertEquals([ExportLib::ROLE_ELEMENT, 'series\Series'], ExportLib::getRole($mTask, 'series', NULL, $this->rank), 'un renvoi vers un module emporté garde son module');
		$this->assertEquals(NULL, ExportLib::getRole($mTask, 'fertilizer', NULL, $this->rank), 'un `json` sans déclaration n\'a pas de rôle');
		$this->assertEquals([ExportLib::ROLE_JSON, 'work\Method'], ExportLib::getRole($mTask, 'methods', NULL, $this->rank), 'un tableau d\'identifiants que la duplication déclare garde son module');
		$this->assertEquals([ExportLib::ROLE_ACCOUNT, NULL], ExportLib::getRole($mTask, 'plannedUsers', NULL, $this->rank), 'un tableau de comptes que la duplication déclare est reconnu');
		$this->assertEquals(NULL, $this->getRoleError($mTask, 'plannedUsers', ExportLib::ROLE_ACCOUNT, NULL), 'un `json` de comptes est admis');
		$this->assertTrue($this->getRoleError($mTask, 'plannedUsers', ExportLib::ROLE_JSON, 'user\Tos') !== NULL, 'un `json` qui vise un module qui ne part pas est refusé');
		$this->assertTrue($this->getRoleError($mTask, 'methods', ExportLib::ROLE_EMPTY, NULL) !== NULL, 'une colonne non nullable ne peut pas partir vide');
		$this->assertTrue($this->getRoleError($mTask, 'series', ExportLib::ROLE_VALUE, NULL) !== NULL, 'un renvoi ne se déclare pas valeur');

		$this->assertTrue(ExportLib::hasReferenceLines($mUnit), 'les unités sans structure sont un référentiel, qui ne part pas');
		$this->assertTrue(ExportLib::hasReferenceLines($mProduct) === FALSE, 'un produit a toujours sa structure');

	}

	/**
	 * La table d'une colonne polymorphe fait foi pour l'export, qui s'arrête sur un type qu'elle ne connait pas :
	 * elle existe pour chaque colonne `ROLE_POLYMORPHIC`, ne nomme que des modules dont l'identifiant peut partir,
	 * et celle des notes suit les types que les packages apportent (`\note\TargetLib::getTypes()`, qui fait foi).
	 */
	public function testPolymorphicTableFitsRoles(): void {

		$tables = ExportLib::POLYMORPHIC;

		$missing = [];
		$stale = [];
		$wrong = [];

		foreach($this->getCarriedModules() as $module => $m) {

			foreach($m->getProperties() as $property) {

				$role = ExportLib::getRole($m, $property, $this->properties[$module][$property] ?? NULL, $this->rank);

				if($role !== NULL and $role[0] === ExportLib::ROLE_POLYMORPHIC and isset($tables[$module][$property]) === FALSE) {
					$missing[] = $module.'::'.$property;
				}

			}

		}

		foreach($tables as $module => $properties) {

			foreach($properties as $property => $types) {

				$role = (isset($this->modules[$module]) and $this->modules[$module]->hasProperty($property)) ?
					ExportLib::getRole($this->modules[$module], $property, $this->properties[$module][$property] ?? NULL, $this->rank) :
					NULL;

				if($role === NULL or $role[0] !== ExportLib::ROLE_POLYMORPHIC or ExportLib::isCarriedRank($this->rank[$module]) === FALSE) {
					$stale[] = $module.'::'.$property;
					continue;
				}

				foreach($types as $type => $targets) {

					if($targets === []) {
						$wrong[] = $module.'::'.$property.' ['.$type.'] ne nomme aucun module';
					}

					foreach($targets as $target) {

						if(isset($this->rank[$target]) === FALSE or $this->rank[$target] === ExportLib::RANK_OUT or $this->modules[$target]->hasProperty('id') === FALSE) {
							$wrong[] = $module.'::'.$property.' ['.$type.'] → '.$target;
						}

					}

				}

			}

		}

		$this->assertEquals([], $missing, 'colonne ROLE_POLYMORPHIC d\'un module emporté par une copie sans table : écrire dans ExportLib::POLYMORPHIC (base/portability/lib/Export.l.php), les modules que désigne chaque valeur de la colonne qui dit le type ; le module d\'un package fermé, que ce fichier publié ne peut pas nommer, sort de la copie par getExportModulesOut() : '.implode(', ', $missing));
		$this->assertEquals([], $stale, 'table polymorphe qui ne désigne plus une colonne ROLE_POLYMORPHIC d\'un module emporté, la retirer : '.implode(', ', $stale));
		$this->assertEquals([], $wrong, 'type d\'une table polymorphe qui vise un module absent, sans `id` ou qui ne part pas : corriger le nom du module, ou, si ce qu\'il désigne ne part vraiment pas, sortir de la copie le module qui porte la colonne (STRUCTURE_OUT ou OUT dans ExportLib) : '.implode(', ', $wrong));

		$types = array_keys(\note\TargetLib::getTypes());
		$typesDeclared = array_keys($tables['note\Target']['targetId'] ?? []);

		$this->assertEquals([], array_values(array_diff($types, $typesDeclared)), 'type d\'objet qu\'un package apporte aux notes (NoteTargetLib::getType()) et que la copie ne sait pas lire : ajouter à ExportLib::POLYMORPHIC, sous note\Target, les modules où son getByIds() cherche l\'identifiant : '.implode(', ', array_diff($types, $typesDeclared)));
		$this->assertEquals([], array_values(array_diff($typesDeclared, $types)), 'type que plus aucun package n\'apporte aux notes, le retirer de ExportLib::POLYMORPHIC : '.implode(', ', array_diff($typesDeclared, $types)));

	}

	/**
	 * Le type d'une colonne décide de ce que l'export lit en base. `ExportLib::getExpression()` fait foi sur la
	 * forme, `TYPES_HEX` la redit pour le rôle : les deux listes se suivent.
	 */
	public function testCarriedTypeIsRead(): void {

		$found = [];
		$hex = [];

		foreach($this->getCarriedModules() as $module => $m) {

			foreach($m->getProperties() as $property) {

				$type = $m->getPropertyType($property);

				$isHex = self::isReadAsHex($type);

				if($isHex === NULL) {
					$found[$type] ??= $module.'::'.$property;
				} else if($isHex) {
					$hex[$type] = TRUE;
				}

			}

		}

		$this->assertEquals([], $found, 'type de colonne d\'un module emporté par une copie que l\'export ne sait pas lire : l\'ajouter au match de ExportLib::getExpression() (base/portability/lib/Export.l.php), en HEX() pour une valeur binaire ou géométrique et alors aussi dans TYPES_HEX, en CAST(… AS CHAR) sinon : '.implode(', ', array_map(fn(string $type, string $property) => $type.' ('.$property.')', array_keys($found), $found)));
		$this->assertEquals([], array_values(array_filter(ExportLib::TYPES_HEX, fn(string $type) => self::isReadAsHex($type) === FALSE)), 'type de ExportLib::TYPES_HEX que ExportLib::getExpression() ne lit pas en HEX() : sa colonne prend le rôle ROLE_HEX et partirait en texte, le déplacer dans la branche HEX() du match');
		$this->assertEquals([], array_values(array_diff(array_keys($hex), ExportLib::TYPES_HEX)), 'type lu en HEX() par ExportLib::getExpression() et absent de ExportLib::TYPES_HEX, l\'y ajouter pour que sa colonne prenne le rôle ROLE_HEX : '.implode(', ', array_diff(array_keys($hex), ExportLib::TYPES_HEX)));

	}

	/** Le type se lit-il en hexadécimal ? `NULL` quand l'export ne sait pas le lire. */
	private static function isReadAsHex(string $type): ?bool {

		try {
			return str_starts_with(ExportLib::getExpression($type, 'x'), 'HEX(');
		} catch(\UnhandledMatchError) {
			return NULL;
		}

	}

	/**
	 * Une méthode publique d'`ExportLib` qui lit une structure (`read()`) est une entrée : sans sa ligne dans
	 * `ENTRIES`, ses appelants ne se relèvent nulle part.
	 */
	public function testEveryReadIsAnEntry(): void {

		$reflection = new \ReflectionClass(ExportLib::class);
		$lines = file($reflection->getFileName());
		$entries = [];

		foreach($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {

			$body = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

			if(str_contains($body, 'self::read(')) {
				$entries[] = strtolower($method->getName());
			}

		}

		sort($entries);
		$declared = array_keys(self::ENTRIES);
		sort($declared);

		$this->assertEquals($declared, $entries, 'méthode publique d\'ExportLib qui lit une structure par read() sans sa ligne dans ENTRIES, ou ligne d\'ENTRIES qui ne nomme plus une telle méthode : la déclarer avec l\'inventaire de ses appelants');

	}

	public function testCallersDeclared(): void {

		$this->assertDeclared('caller', self::CALLERS, 'appel à ExportLib::export() hors des tests : il fait sortir une structure de la production, le déclarer dans CALLERS avec ce qu\'il fait de l\'envoi, après la fiche de sécurité de son lot, et jamais depuis une route qui rend la copie à qui la demande');
		$this->assertDeclared('callerPortability', self::CALLERS_PORTABILITY, 'appel à ExportLib::exportPortability() hors des tests : il rend une structure à son propriétaire, le déclarer dans CALLERS_PORTABILITY avec ce qu\'il fait de l\'envoi, après la fiche de sécurité de son lot');

	}

	/**
	 * Une clé `<fichier>:{closure}` vaudrait pour toute closure du fichier, celle d'une route comprise : l'appel
	 * se range dans une méthode nommée d'un Lib, qui se déclare seule.
	 */
	public function testCallerIsNamed(): void {

		$this->assertEquals([], $this->unnamed, 'appel à ExportLib::export() ou ExportLib::exportPortability() écrit hors de toute fonction nommée, dans la closure d\'une route ou à la racine d\'un fichier : le placer dans une méthode nommée d\'un Lib et déclarer celle-ci dans CALLERS ou CALLERS_PORTABILITY selon l\'entrée, aucune déclaration ne couvre une closure : '.implode(', ', $this->unnamed));

		$declared = [];

		foreach(array_keys(self::CALLERS + self::CALLERS_PORTABILITY) as $key) {

			if(self::isNamed(substr($key, strrpos($key, ':') + 1)) === FALSE) {
				$declared[] = $key;
			}

		}

		$this->assertEquals([], $declared, 'déclaration de CALLERS ou CALLERS_PORTABILITY au nom d\'une closure ou d\'un appel hors fonction, qui couvrirait toutes les closures de son fichier : la retirer et nommer la méthode qui appelle : '.implode(', ', $declared));

	}

	public function testCallerNameDetector(): void {

		$this->assertTrue(self::isNamed('copy'), 'une méthode nommée');
		$this->assertFalse(self::isNamed('{closure}'), 'une closure');
		$this->assertFalse(self::isNamed('{hors fonction}'), 'un appel hors de toute fonction');

		$tokens = \dev\SentinelLib::getTokens('<?php
			\portability\ExportLib::export($eStructure, $commit, $send);
			new Page()->cli(\'index\', function($data) {
				\portability\ExportLib::export($data->eStructure, $commit, $send);
			});
			class XLib {
				function a() { return fn() => \portability\ExportLib::export($eStructure, $commit, $send); }
			}
		');

		$this->assertEquals(['{hors fonction}' => 2, '{closure}' => 4, 'a' => 7], self::findCallers($tokens, FALSE, 'export'), 'un appel hors fonction et celui d\'une closure de route sortent sous un nom refusé, celui d\'une closure écrite dans une méthode sous le nom de la méthode');

	}

	public function testCallDetector(): void {

		$tokens = \dev\SentinelLib::getTokens('<?php
			class XLib {
				function a() { return \portability\ExportLib::export($eStructure, $commit, $send); }
				function b() { return ExportLib::export($eStructure, $commit, $send); }
				function c() { return ExportLib::getManifest(); }
				function d() { return \structure\DemoExportLib::export($commit); }
				function e() { return $export->export(); }
				function f() { return \portability\ExportLib :: export ($eStructure, $commit, $send); }
				function g() { return \portability\exportlib::export($eStructure, $commit, $send); }
				function h() { return \portability\ExportLib::exportPortability($eStructure, $eUser, $begin, $send); }
				function i() { return ExportLib::exportPortability($eStructure, $eUser, $begin, $send); }
			}
		');

		$this->assertEquals(['a' => 3, 'b' => 4, 'f' => 8, 'g' => 9], self::findCallers($tokens, TRUE, 'export'), 'dans le package, chaque appel à ExportLib::export() est relevé sous le nom de sa fonction, espacé ou sans la casse compris, pas une autre méthode du Lib ni l\'export d\'un autre Lib');
		$this->assertEquals(['a' => 3, 'f' => 8, 'g' => 9], self::findCallers($tokens, FALSE, 'export'), 'hors du package, un ExportLib sans espace de noms est celui d\'un autre package');
		$this->assertEquals(['h' => 10, 'i' => 11], self::findCallers($tokens, TRUE, 'exportportability'), 'un appel à ExportLib::exportPortability() est relevé sous son entrée, et seulement sous elle');

		$tokens = \dev\SentinelLib::getTokens('<?php
			new Page()->post(\'send\', function($data) {
				\portability\ExportLib::export($data->eStructure, $commit, $send);
			});
		');

		$this->assertEquals(['{closure}' => 3], self::findCallers($tokens, FALSE, 'export'), 'un appel depuis la closure d\'une route est relevé');

	}

	/**
	 * Les modules emportés, par leur nom.
	 *
	 * @return array<string, \ModuleModel>
	 */
	private function getCarriedModules(): array {
		return array_filter($this->modules, fn(\ModuleModel $m) => ExportLib::isCarriedRank($this->rank[$m->getModule()]));
	}

	/**
	 * Ce qui empêche un rôle déclaré de convenir à une colonne, avec le geste, ou `NULL` s'il convient.
	 */
	private function getRoleError(\ModuleModel $m, string $property, string $role, ?string $target): ?string {

		$type = $m->getPropertyType($property);
		$isDeclaredType = in_array($type, ExportLib::TYPES_DECLARED, TRUE);
		$isInteger = ($isDeclaredType and $type !== 'json');
		$isElement = ($m->getPropertyToModule($property) !== NULL);
		$isTargetCarried = ($target !== NULL and isset($this->rank[$target]) and $this->rank[$target] !== ExportLib::RANK_OUT);

		if(in_array($role, [ExportLib::ROLE_JSON, ExportLib::ROLE_INTEGER], TRUE)) {

			if($role === ExportLib::ROLE_JSON and $type !== 'json') {
				return 'ROLE_JSON ne vaut que pour un `json`';
			}

			if($role === ExportLib::ROLE_INTEGER and $isInteger === FALSE) {
				return 'ROLE_INTEGER ne vaut que pour un `int32` ou un `int64`';
			}

			return $isTargetCarried ? NULL : 'le module visé n\'existe pas ou ne part pas : ROLE_ACCOUNT pour des comptes, sinon ROLE_EMPTY sur une colonne nullable, ou sortir le module';

		}

		return match($role) {
			ExportLib::ROLE_ACCOUNT => ($isDeclaredType and $target === NULL) ? NULL : 'ROLE_ACCOUNT ne se déclare que pour un `json` ou un entier, sans module visé',
			ExportLib::ROLE_POLYMORPHIC => ($isInteger and $target !== NULL and $target !== $property and $m->hasProperty($target)) ? NULL : 'ROLE_POLYMORPHIC vaut pour un entier et nomme la colonne du même module qui dit le type',
			ExportLib::ROLE_EMPTY => $m->isPropertyNull($property) ? NULL : 'la colonne n\'est pas nullable : ROLE_DEFAULT si elle a un défaut, sinon sortir le module',
			ExportLib::ROLE_DEFAULT => ($isElement === FALSE and $m->isPropertyNull($property) === FALSE and $m->getDefaultValue($property) !== NULL) ? NULL : 'ROLE_DEFAULT vaut pour une colonne non nullable qui a un défaut, hors renvoi : ROLE_EMPTY si elle est nullable',
			ExportLib::ROLE_ELEMENT => ($isElement and $target === $m->getPropertyToModule($property) and $isTargetCarried and $m->isPropertyNull($property)) ? NULL : 'ROLE_ELEMENT ne se déclare que pour un renvoi nullable vers un module emporté, dont la ligne peut être celle d\'une autre structure, avec son module : retirer la déclaration, et sortir le module si le renvoi n\'est pas nullable',
			ExportLib::ROLE_VALUE => ($isDeclaredType and $target === NULL) ? NULL : 'ROLE_VALUE ne se déclare que pour un `json`, un `int32` ou un `int64` : une autre colonne l\'a déjà par dérivation',
			default => 'rôle inconnu ou dérivé du modèle, qui ne se déclare pas',
		};

	}

	/**
	 * Le module qui sert de témoin à un détecteur, ou un échec qui le nomme s'il a disparu.
	 */
	private function getWitness(string $module): ?\ModuleModel {

		$this->assertTrue(isset($this->modules[$module]), 'le module témoin '.$module.' n\'existe plus, en choisir un autre dans ExportSentinelTest');

		return $this->modules[$module] ?? NULL;

	}

	private static function isNamed(string $function): bool {
		return in_array($function, self::UNNAMED, TRUE) === FALSE;
	}

	/**
	 * Les fonctions qui appellent l'entrée `$entry` d'`ExportLib`, nommée en minuscules, par leur nom, avec la
	 * ligne du premier appel.
	 *
	 * @return array<string, int>
	 */
	public static function findCallers(array $tokens, bool $isPackage, string $entry): array {

		$found = [];
		$functions = self::getFunctions($tokens);

		foreach(self::findCalls($tokens, $isPackage, $entry) as $position => $line) {

			$name = self::UNNAMED[1];

			foreach($functions as [$open, $close]) {

				if($position > $open and $position < $close) {
					$name = self::getFunctionName($tokens, $open);
				}

			}

			$found[$name] ??= $line;

		}

		return $found;

	}

	/**
	 * Les appels à l'entrée `$entry` d'`ExportLib`, la ligne de chacun par sa position dans les jetons. D'autres packages ont
	 * leur `ExportLib` : le nom sans espace de noms ne désigne celui-ci que dans un fichier du package.
	 *
	 * @return array<int, int>
	 */
	private static function findCalls(array $tokens, bool $isPackage, string $entry): array {

		$lines = [];

		for($i = 2; $i < count($tokens) - 1; $i++) {

			if(
				$tokens[$i - 1][0] === T_DOUBLE_COLON and
				strtolower($tokens[$i][1]) === $entry and
				$tokens[$i + 1][0] === '(' and
				(
					str_ends_with('\\'.strtolower($tokens[$i - 2][1]), '\\portability\\exportlib') or
					($isPackage and strtolower($tokens[$i - 2][1]) === 'exportlib')
				)
			) {
				$lines[$i] = $tokens[$i][2];
			}

		}

		return $lines;

	}

}
?>
