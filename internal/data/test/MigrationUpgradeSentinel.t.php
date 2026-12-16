<?php
namespace data;

/**
 * Inventaire des scripts de `migration/*.php` et du `migration/` des packages, que `data/upgrade` joue sur
 * toute installation qui porte leur dossier.
 *
 * Le contrat qu'elle tient : un script se joue seul, sur une base dont on ne sait rien, et des années
 * après son écriture, sur une copie publique qui n'a ni les `.md`, ni les scripts de `page/configure/`,
 * ni la base de l'équipe (`migration/README.md`, « Le script de la base commune »). Chaque écart se
 * découvrirait chez quelqu'un qui ne connaît pas le lot :
 *
 * - **un script sans son `.md` dans `migration/`**, journal unique quel que soit le dossier du script, n'a
 *   ni raison ni précautions, et la porte du push ne le voit pas ;
 * - **un script qui ne rend pas une classe de `\data\UpgradeLib`** arrête `data/upgrade` entier, et le
 *   témoin du plancher (`\data\UpgradeFloorLib`) n'écrit pas de `run()`, que sa classe interdit ;
 * - **un script qui appelle une route de `page/configure/`** casse dès que `/enprod` la retire, et
 *   partout dans la copie publique, qui ne la porte pas ;
 * - **un script qui écrit un nom de base** ne joue que dans l'environnement de son auteur : la base
 *   change de nom entre la dev, la production, la démonstration et une installation publiée ;
 * - **un `.md` dont les blocs ne nomment pas son script**, ou qui, écrit en étapes, n'a pas d'étape `script`,
 *   se joue à la main, sans lui ;
 * - **un script qui détruit sans `IRREVERSIBLE`** se joue sans que personne ait lu ce qui se perd, et hors
 *   de la dev c'est ce nom qu'`accept=` demande ;
 * - **un `ADD COLUMN … NOT NULL` sans `DEFAULT`** fait échouer tout `INSERT` de l'ancien code, qui ne connaît
 *   pas la colonne, pendant l'intervalle entre le script et le déploiement du code qui la lit ;
 * - **un script borné par `SERVERS` qui porte du schéma** laisse une installation sans la table ou la colonne
 *   que le code tiré y lit : seul ce qui ne change pas le schéma se borne à ses serveurs ;
 * - **un script hors de `migration/`** ne se joue que si son dossier est le `migration/` d'un package ;
 * - **un script publié qui nomme la table d'un module privé** lève sur une installation qui n'a pas ce module ;
 * - **un script qui retire un index sans le lire par `SchemaLib::getIndexes()`** le cherche sous le nom qu'il
 *   porte chez son auteur, alors que le cadriciel nomme un index d'après son rang ou sa clé dans le `.yml` et
 *   qu'une autre base, d'une autre histoire, le porte sous un autre nom : il ne le trouve pas, puis un
 *   `DROP COLUMN` de la même colonne lève ;
 * - **un `check()` qui lit la sélection complète d'un module** (`getSelection()`), lui ou une méthode du
 *   script qu'il appelle, lève dès que le module déclare une colonne qu'un script plus récent n'a pas encore
 *   posée : `data/upgrade` entier rappelle `check()` de chaque script avec le code du jour ;
 * - **un `run()` qui lit la sélection complète d'un module**, lui ou une méthode du script qu'il appelle, lève
 *   de même sur une base en retard, que `data/upgrade` rattrape en jouant chaque `run()` sur le code du jour ;
 * - **un `check()` ou un `run()` qui appelle une Lib de module**, lui ou une méthode du script qu'il appelle : une
 *   Lib lit la sélection complète de son module (`getById()`, `getAll()`), et rien dans le source du script ne la
 *   sépare de celle qui lit par colonnes nommées. Passent les Libs de `\data\`, une écriture générée que le
 *   `.l.php` ne surcharge pas (`create()`, `update()`, `updateCollection()`, `delete()`), et les méthodes de
 *   `LIB_PERMISES` ou du fichier `LIB_PERMISES_FICHIER` d'un package fermé, dont le corps garde son empreinte, n'appelle que ce qu'elles déclarent et n'atteint, de
 *   proche en proche, aucune lecture de `getSelection()`, `getById()` ou `getByIds()`. Les méthodes atteintes
 *   n'ont pas d'empreinte : une colonne ajoutée à leur `select()` passe.
 *
 * Les refus de l'index et de `check()` ne visent que les scripts datés de `PAR_COLONNES_DEPUIS` ou après, ceux
 * de `run()` les scripts datés de `RUN_PAR_COLONNES_DEPUIS` ou après. Le premier refuse
 * plus large que le retrait par le nom, ses faux positifs dits par `getIndexDropsByName()`. Ils ont leurs angles
 * morts : un `DROP INDEX` d'un nom en dur dans un script qui appelle aussi `getIndexes()`, pour une autre table
 * ou un autre index, passe ; un `RENAME INDEX` et un `DROP FOREIGN KEY` nomment aussi leur index, et la
 * sentinelle ne les cherche pas ; elle ne voit ni une sélection passée par `model()->getProperties()`, ni un
 * `::model()->get()` sans `select()`, qui lit aussi tout le module, ni une méthode ou une Lib appelée par un nom
 * calculé. Dans les Libs atteintes depuis une méthode de `LIB_PERMISES`, un appel qui passe par une Lib de
 * `\dev\`, journal d'erreur compris, n'est pas suivi, ni une méthode atteinte autrement que par `self::`,
 * `static::`, `parent::` ou le nom de sa Lib. Une exception de `LIB_PERMISES` que plus aucun script n'appelle
 * reste sans que rien ne le signale : elle vaut pour les scripts à venir.
 *
 * `IRREVERSIBLE`, `NOT_BEFORE` et `SERVERS` se lisent par `UpgradeDeclarationLib`, comme Mycelium les lit : une
 * valeur que ce lecteur refuse est refusée ici, et les mots de `SERVERS` par `UpgradeLib::readServers()`.
 *
 * Limite des formes SQL : seules se voient les chaînes de l'instruction qui écrit la requête. Une définition de
 * colonne passée par une variable ou une constante (`'.$definition.'`), un `ADD (a int, b int)` entre
 * parenthèses, ou un nom de table calculé (`'aidWatch'.$name`) ne se lisent pas, et ce script-là reste relu.
 *
 * Angles morts du script borné par `SERVERS`, que la lecture de son source ne voit pas : une Lib appelée par
 * le script et qui change elle-même le schéma (`\x\InstallLib::install()`), un verbe SQL passé par une variable
 * ou par `sprintf`, une méthode appelée par un nom calculé (que `DynamicCallSentinel` refuse par ailleurs), et
 * `MigrateLib::all()`, qui joue les `doNN` des bases de structure. Un script borné se relit donc aussi pour cela.
 *
 * Les scripts qui nomment une classe fermée sont l'affaire de `ClosedBoundarySentinel`, qui lit
 * `migration/*.php` comme tout fichier publié ; ceux du code fermé vivent dans le `migration/` de leur
 * package, privé à l'export avec lui.
 *
 * Lancement : dev/test package=data file=MigrationUpgradeSentinel
 */
class MigrationUpgradeSentinelTest extends \dev\SentinelTest {

	/**
	 * La date de nom à partir de laquelle le `.md` d'un script ne redit plus ce que ses constantes portent :
	 * un `.md` ne se réécrit pas après son push, ceux d'avant gardent donc leur bloc.
	 */
	const CONSTANTES_DEPUIS = '2026-11-10';

	/**
	 * La date de nom à partir de laquelle un script retire un index par ses colonnes et un `check()` ne lit que
	 * des colonnes qu'il nomme : personne ne réécrit un script après son push, ceux d'avant restent tels quels.
	 */
	const PAR_COLONNES_DEPUIS = '2026-11-29';

	/**
	 * La date de nom à partir de laquelle `run()` ne lit lui aussi que des colonnes qu'il nomme. Les scripts
	 * d'avant lisent une sélection complète, et aucun ne se réécrit après son push.
	 */
	const RUN_PAR_COLONNES_DEPUIS = '2026-12-09';

	/**
	 * La date de nom à partir de laquelle un `.md` qui nomme une entité de la base commune a son script, ou
	 * NULL. Elle se pose avec la porte de `/push` qui exige ce script, jamais avant : sans la porte, le refus
	 * tomberait sur celui qui tire, pas sur celui qui pousse.
	 */
	const SCRIPT_DEPUIS = NULL;

	/**
	 * Les tables de modules privés à l'export que nomme un script publié, par site, avec leur raison. La
	 * déclaration est l'inventaire de ces scripts ; c'est le code du script qui fait foi.
	 */
	const TABLES_PRIVEES = [
		'migration/2026-11-04-plant-modeles-reference.php:analyzeReport' => 'Sa colonne `plant` suit les modèles comme les autres : la table ne se lit que derrière `hasTable()` (`hasColumn()` privé du script), une installation sans ce package la saute.',
		'migration/2026-11-15-cgu-acceptation-abonnement-et-envoi-sans-ecran.php:subscription' => 'Aucune table nommée : `subscription` est une valeur de l\'enum `userTos.mode`.',
		'migration/2026-11-14-stripe-reversement-purge.php:stripe' => 'Aucune table nommée : le `stripe` lu est celui de la valeur `payment.stripe-reversal`, une valeur de `queueTask.action`, pas la table du connecteur.',
		'commercialisation/amap/migration/2026-11-25-amap-absences-reprise.php:subscription' => 'Aucune table nommée : `subscription` est la colonne de `amap\\SubscriptionRequest` qui renvoie à la souscription de l\'AMAP, lue par une sélection.',
		'commercialisation/amap/migration/2026-11-25-amap-echeances-arrondies.php:subscription' => 'Même raison : la colonne `subscription` d\'un module d\'amap, lue par une sélection.',
		'commercialisation/amap/migration/2026-11-25-amap-echeancier-notes-dev.php:subscription' => 'Même raison : la colonne `subscription` d\'un module d\'amap, dans la jointure sur `amap\\Subscription`.',
		'commercialisation/amap/migration/2026-11-25-amap-echeancier-reprise.php:subscription' => 'Aucune table nommée : `subscription mode` est le libellé d\'une étape surveillée du script.',
		'commercialisation/amap/migration/2026-11-26-amap-facture-reprise.php:subscription' => 'Même raison que les autres scripts d\'amap : la colonne `subscription` d\'un module d\'amap, lue par une sélection.',
		'commercialisation/pass/migration/2026-12-05-abonnement-cagnotte.php:subscription' => 'Aucune table nommée : `subscription` est une valeur de l\'enum `passOffer.paymentMode`, que le script pose.',
		'migration/2026-11-22-api-webhooks-erreur-abonnement.php:subscription' => 'Aucune table nommée : `subscription` est une valeur de l\'enum `apiWebhookDelivery.error`, que le script pose sur une table de la base commune.',
	];

	/**
	 * Les méthodes de Lib qu'un `check()` ou un `run()` daté de sa règle peut appeler, chacune avec les appels de son
	 * corps et sa raison. Une méthode, pas un script : la raison vaut pour les scripts à venir. La raison tient tant
	 * que le corps n'appelle que ce qu'il déclare et garde son empreinte (`getBodyPrint()`, sans commentaire ni
	 * espace), ce que `testUneLibPermiseNAppelleQueCeQuElleDeclare()` vérifie : une colonne ajoutée à un `select()`
	 * change l'empreinte, et l'exception se relit avant de prendre la nouvelle.
	 *
	 * Un package fermé à la publication déclare les siennes dans son `test/`, sous le nom de `LIB_PERMISES_FICHIER`,
	 * au même format : la déclaration part ou reste avec son package, et la copie publique n'en nomme aucune
	 * (`ClosedBoundarySentinel`). Ce fichier ne va pas dans un dossier `migration/`, où il compterait pour un script.
	 */
	const LIB_PERMISES_FICHIER = 'migration-upgrade-libs.json';

	const LIB_PERMISES = [
		'aggregate\CalendarLib::getFrozen' => [
			'appels' => [],
			'empreinte' => '65a30f192c46',
			'raison' => 'Ne lit pas la base : rend le calendrier figé du dépôt (`require self::FILE`).',
		],
		'aggregate\CalendarLib::seed' => [
			'appels' => ['aggregate\CalendarLib::createCollection', 'aggregate\CalendarLib::deleteOffline', 'aggregate\CalendarLib::deleteOnline'],
			'empreinte' => '4ac74cc79b8c',
			'raison' => 'Lit l\'espèce par `select([\'id\', \'fqn\'])` et réécrit la table qu\'il sème.',
		],
		'payment\MethodLib::create' => [
			'appels' => ['parent::create', 'payment\MethodLib::clearCache', 'payment\MethodLib::prepareCardProvider'],
			'empreinte' => '4012dbac020a',
			'raison' => 'Lit les prestataires de la structure par `select([\'cardProvider\', \'cardProviderOther\'])` (`getCardKeys()`), puis insère par l\'écriture générée.',
		],
		'payment\MethodLib::getCreatedWero' => [
			'appels' => [],
			'empreinte' => '2d7c113caff8',
			'raison' => 'Lit les moyens de paiement par sept colonnes nommées.',
		],
		'payment\MethodLib::getPropertiesCreate' => [
			'appels' => [],
			'empreinte' => '2032c10dabb0',
			'raison' => 'Ne lit pas la base : rend une liste de propriétés.',
		],
		'reference\PhytoUsageLib::getCropKey' => [
			'appels' => ['reference\PhytoUsageLib::getLabel'],
			'empreinte' => '9a1d9634b819',
			'raison' => 'Ne lit pas la base : met en minuscules le libellé d\'une culture du référentiel du code.',
		],
		'reference\PhytoUsageLib::getPlantsByCrop' => [
			'appels' => [],
			'empreinte' => 'ce654e9ca240',
			'raison' => 'Lit l\'espèce par `select(\'id\', \'fqn\')`.',
		],
		'toolbox\FertilizationLib::getReference' => [
			'appels' => [],
			'empreinte' => '321ad63ea685',
			'raison' => 'Ne lit pas la base : rend le référentiel figé du dépôt (`require self::REFERENCE_FILE`).',
		],
		'toolbox\FertilizationLib::seedReference' => [
			'appels' => ['reference\ToolboxFertilizationCropLib::create', 'reference\ToolboxFertilizationCropLib::delete', 'reference\ToolboxFertilizationMaterialLib::create', 'reference\ToolboxFertilizationMaterialLib::delete', 'reference\ToolboxFertilizationSourceLib::create', 'reference\ToolboxFertilizationSourceLib::delete', 'reference\ToolboxFertilizationYieldLib::create', 'reference\ToolboxFertilizationYieldLib::delete'],
			'empreinte' => 'b75fd9e1be11',
			'raison' => 'Lit l\'espèce par `select([\'id\', \'fqn\'])` et les quatre tables qu\'il vide par `select([\'id\'])`, puis écrit par les écritures générées.',
		],
	];

	public function testLesScriptsTiennentLeContrat(): void {

		$markdowns = $this->getMigrationFiles('.md');
		$directories = $this->getPlayedDirectories();
		$found = [];

		$reasonsIgnored = $this->isPublishedCopy() ? ['sans son .md'] : [];

		foreach($this->getScriptFiles() as $file => $path) {

			$name = basename($file, '.php');

			foreach($this->getPlacementBreaches($file, $directories) as $reason) {
				$found[] = $file.' ('.$reason.')';
			}

			foreach(array_diff($this->getBreaches($name, file_get_contents($path), array_key_exists('migration/'.$name.'.md', $markdowns) ? file_get_contents($markdowns['migration/'.$name.'.md']) : NULL), $reasonsIgnored) as $reason) {
				$found[] = $file.' ('.$reason.')';
			}

		}

		$this->assertEquals([], $found, 'script de migration/ qui ne se jouerait pas seul sur une autre installation, c\'est le script ou son .md qui se corrige, cf. migration/README.md, « Le script de la base commune » : '.implode(' · ', $found));

	}

	public function testUnScriptPublieNeNommePasUneTablePrivee(): void {

		if($this->isPublishedCopy()) {
			return;
		}

		$tables = $this->getPrivateTables();

		$this->assertTrue($tables !== [], 'aucune table privée relevée : le relevé ne voit plus les modules');

		foreach($this->getScriptFiles() as $file => $path) {

			if(\main\MainSetting::isExportPrivate($file)) {
				continue;
			}

			foreach($this->getPrivateTableSites(file_get_contents($path), $tables) as $table => $line) {
				$this->addFoundKey('tablePrivee', $file, $table, $line);
			}

		}

		$this->assertDeclared('tablePrivee', self::TABLES_PRIVEES, 'script publié qui nomme la table d\'un module privé, qu\'une installation publiée ne porte pas : le déplacer dans le migration/ de ce package, ou garder la table derrière hasTable() et déclarer le site');

	}

	public function testUnMdDeLaBaseCommuneASonScript(): void {

		$found = (self::SCRIPT_DEPUIS === NULL) ? [] : $this->getMissingScripts(self::SCRIPT_DEPUIS);

		$this->assertEquals([], $found, 'fichier de migration/ qui nomme une entité de la base commune sans script, donc qu\'aucune installation ne jouera : écrire le script de même nom, cf. migration/README.md, « Le script de la base commune » : '.implode(' · ', $found));

	}

	public function testUneLibPermiseNAppelleQueCeQuElleDeclare(): void {

		[$permises, $found] = $this->getLibPermises();
		$found = array_merge($found, $this->getPermittedBreaches($permises));

		foreach($permises as $permise => $permis) {
			if(array_key_exists('empreinte', $permis) === FALSE) {
				[$package, $rest] = explode('\\', $permise, 2);
				[$class, $method] = explode('::', $rest);
				$body = $this->findLibMethod($package, $class, $method);
				$found[] = $permise.' : sans empreinte de son corps'.($body === NULL ? '' : ', \'empreinte\' => \''.self::getBodyPrint($body[2]).'\'');
			}
		}

		$this->assertEquals([], $found, 'méthode de LIB_PERMISES ou du fichier d\'un package dont le corps a changé depuis sa raison, ou fichier de package faussé : relire le corps et ses appelés, puis mettre à jour ses appels et sa raison, ou retirer l\'exception si elle lit une sélection complète, le script lisant alors par colonnes nommées, cf. migration/README.md : '.implode(' · ', $found));

	}

	/**
	 * Le détecteur éprouvé sur des scripts écrits ici, un par écart : sans eux, il resterait vert sur un
	 * répertoire qui ne porte encore aucun script.
	 */
	public function testLeDetecteurSaitEchouer(): void {

		$name = '2026-11-01-exemple';
		$script = '<?php'."\n".'return new class extends \data\UpgradeLib {'."\n".'	public function check(): bool { return \data\SchemaLib::hasColumn($this->getBases()[0], \'userUser\', \'status\'); }'."\n".'	public function run(): void { new \ModuleAdministration(\'user\User\')->init(); }'."\n".'};'."\n";
		$markdown = "## Vérifier\n\n```bash\nphp framework/lime.php -e dev data/upgrade dry=1 only=".$name."\n```\n\n## Jouer\n\n```bash\nphp framework/lime.php -e dev data/upgrade only=".$name."\n```\n\n## En production\n\n```bash\nphp framework/lime.php -e prod data/upgrade only=".$name."\n```\n";

		$this->assertEquals([], $this->getBreaches($name, $script, $markdown), 'le script conforme passe');

		$this->assertEquals(['sans son .md'], $this->getBreaches($name, $script, NULL));
		$this->assertEquals(['ne rend pas une classe de \data\UpgradeLib'], $this->getBreaches($name, str_replace('extends \data\UpgradeLib', 'extends \data\SchemaLib', $script), $markdown));
		$this->assertEquals(['appelle une route de page/configure/ : user/configure/userStatus'], $this->getBreaches($name, str_replace('new \ModuleAdministration(\'user\User\')->init();', 'exec(\'php framework/lime.php -e prod user/configure/userStatus\');', $script), $markdown));
		$this->assertEquals(['écrit un nom de base : dev_ouvretaferme'], $this->getBreaches($name, str_replace('$this->getBases()[0]', '\'dev_ouvretaferme\'', $script), $markdown));
		$this->assertEquals(['écrit un nom de base : demo_ouvretaferme'], $this->getBreaches($name, str_replace('$this->getBases()[0]', '\'demo_ouvretaferme\'', $script), $markdown));
		$this->assertEquals(['## Vérifier ne joue pas data/upgrade dry=1 only='.$name], $this->getBreaches($name, $script, str_replace('dry=1 only=', 'only=', $markdown)));
		$this->assertEquals(['## Jouer ne joue pas data/upgrade only='.$name], $this->getBreaches($name, $script, str_replace('-e dev data/upgrade only=', '-e dev data/upgrade only=autre-', $markdown)));
		$this->assertEquals(['## En production ne joue pas data/upgrade only='.$name], $this->getBreaches($name, $script, str_replace('-e prod data/upgrade', '-e prod data/migrate', $markdown)));

		$floor = str_replace(['extends \data\UpgradeLib', '	public function run(): void { new \ModuleAdministration(\'user\User\')->init(); }'."\n"], ['extends \data\UpgradeFloorLib', ''], $script);
		$this->assertEquals([], $this->getBreaches($name, $floor, $markdown), 'le témoin du plancher sans run() passe');
		$this->assertEquals(['un témoin du plancher porte check() et pas run(), que sa classe interdit'], $this->getBreaches($name, str_replace('extends \data\UpgradeLib', 'extends \data\UpgradeFloorLib', $script), $markdown));

		$this->assertEquals(['du code hors de la classe'], $this->getBreaches($name, str_replace('};', '};'."\n".'echo 1;', $script), $markdown));

		$run = 'new \ModuleAdministration(\'user\User\')->init();';
		$irreversible = '	const IRREVERSIBLE = \'la colonne\';'."\n";
		$class = '\data\UpgradeLib {'."\n";

		// Un script borné à ses serveurs ne porte aucune forme de schéma, dans ses chaines comme dans son code
		$servers = '	const SERVERS = \'production\';'."\n";
		$bounded = str_replace($class, $class.$servers, $script);

		$this->assertEquals([], $this->getBreaches($name, str_replace($run, '\user\User::model()->whereId(0)->delete(); // ALTER TABLE, ->init( et rebuild( en commentaire', $bounded), $markdown), 'une reprise bornée passe');
		$this->assertEquals(['borné par SERVERS et porte du schéma, qui se joue partout : ->init('], $this->getBreaches($name, $bounded, $markdown));

		foreach([
			'\data\SchemaLib::exec(\'ALTER TABLE `userUser` ADD COLUMN `x` int DEFAULT 0\');' => 'ALTER TABLE',
			'\data\SchemaLib::exec(\'CREATE TABLE `x` (id int)\');' => 'CREATE',
			'\data\SchemaLib::exec(\'RENAME TABLE `x` TO `y`\');' => 'RENAME',
			'new \ModuleAdministration(\'user\User\')->rebuild();' => 'rebuild(',
			'\data\SchemaLib::dropTable(\'x\');' => 'dropTable(',
			'new \ModuleAdministration(\'user\User\')->createTable();' => 'createTable(',
			'new \ModuleAdministration(\'user\User\')->createDatabase();' => 'createDatabase(',
			'new \ModuleAdministration(\'user\User\')->dropDatabase();' => 'dropDatabase(',
			'\data\SchemaLib::exec(\'alter  table `userUser` add column `x` int default 0\');' => 'ALTER TABLE',
			'\data\SchemaLib::exec(\'create table `x` (id int)\');' => 'CREATE',
			'\data\SchemaLib::exec(\'Rename Table `x` to `y`\');' => 'RENAME',
			'\data\SchemaLib::exec(\'alter table `userUser` drop index `x`\');' => 'ALTER TABLE, DROP',
		] as $statement => $form) {
			$this->assertEquals(array_map(fn(string $found) => 'borné par SERVERS et porte du schéma, qui se joue partout : '.$found, explode(', ', $form)), array_values(array_filter($this->getBreaches($name, str_replace($run, $statement, $bounded), $markdown), fn(string $breach) => str_starts_with($breach, 'borné'))), $statement);
		}

		$this->assertEquals(['borné par SERVERS et porte du schéma, qui se joue partout : DROP'], array_values(array_filter($this->getBreaches($name, str_replace([$run, $class.$servers], ['\data\SchemaLib::exec(\'ALTER TABLE `userUser` DROP COLUMN `x`\');', $class.$servers.$irreversible], $bounded), $markdown), fn(string $breach) => str_contains($breach, ': DROP'))), 'un retrait borné');
		$this->assertTrue(in_array('borné par SERVERS et porte du schéma, qui se joue partout : UpgradeFloorLib', $this->getBreaches($name, str_replace('extends \data\UpgradeLib', 'extends \data\UpgradeFloorLib', $bounded), $markdown), TRUE), 'un témoin du plancher ne se borne pas');

		$this->assertEquals(['constante illisible : SERVERS must name servers among production, démo, bac à sable, dev, separated by a comma and a space'], $this->getBreaches($name, str_replace([$run, $servers], ['\user\User::model()->whereId(0)->delete();', '	const SERVERS = \'production,poste\';'."\n"], $bounded), $markdown), 'les mots de la clé Serveurs, sans le poste');
		$this->assertEquals(['constante illisible : SERVERS must be NULL or a string between single quotes'], $this->getBreaches($name, str_replace([$run, $servers], ['\user\User::model()->whereId(0)->delete();', '	const SERVERS = "production";'."\n"], $bounded), $markdown));

		foreach([
			'\data\SchemaLib::exec(\'ALTER TABLE t DROP COLUMN c\');' => 'DROP COLUMN',
			'\data\SchemaLib::exec(\'ALTER TABLE t drop column c\');' => 'drop column',
			'\data\SchemaLib::exec(\'ALTER TABLE t DROP `c`\');' => 'DROP `c`',
			'\data\SchemaLib::exec(\'DROP TABLE t\');' => 'DROP TABLE',
			'\data\SchemaLib::exec(\'RENAME TABLE a TO b\');' => 'RENAME TABLE',
			'\data\SchemaLib::exec(\'ALTER TABLE t CHANGE a b int\');' => 'CHANGE a b',
			'\data\SchemaLib::exec(\'ALTER TABLE t CHANGE COLUMN `a` `b` int\');' => 'CHANGE COLUMN `a` `b`',
			'\data\SchemaLib::exec(\'TRUNCATE TABLE t\');' => 'TRUNCATE TABLE',
			'\data\SchemaLib::exec(\'ALTER TABLE t DROP PARTITION p\');' => 'DROP PARTITION',
			'new \ModuleAdministration(\'user\User\')->dropTable();' => 'dropTable(',
			'new \ModuleAdministration(\'user\User\')->dropDatabase();' => 'dropDatabase(',
			'\data\SchemaLib::exec(\'ALTER TABLE t RENAME COLUMN a TO b\');' => 'RENAME COLUMN',
			'new \ModuleAdministration(\'user\User\')->rebuild([]);' => 'rebuild(',
		] as $statement => $destructive) {
			$this->assertEquals(['détruit sans déclarer IRREVERSIBLE : '.$destructive], $this->getBreaches($name, str_replace($run, $statement, $script), $markdown), $statement);
			$this->assertEquals([], $this->getBreaches($name, str_replace([$run, $class], [$statement, $class.$irreversible], $script), $markdown), $statement.' avec sa constante');
		}

		foreach([
			'\data\SchemaLib::exec(\'ALTER TABLE t ALTER COLUMN c DROP DEFAULT\');',
			'\data\SchemaLib::exec(\'ALTER TABLE t DROP INDEX i, ADD UNIQUE INDEX i (c)\');',
			'\data\SchemaLib::exec(\'ALTER TABLE t RENAME INDEX a TO b\');',
			'\data\SchemaLib::exec(\'ALTER TABLE t DROP  INDEX i\');',
			'\data\SchemaLib::exec(\'ALTER TABLE t DROP'."\n\t\t".'INDEX i\');',
			'\data\SchemaLib::exec(\'ALTER TABLE t RENAME  KEY a TO b\');',
			'\data\SchemaLib::exec(\'ALTER TABLE t CHANGE `a` `a` int\');',
			'throw new \Exception(\'la requête change de forme\');',
			'// DROP COLUMN cité'."\n".'		'.$run,
			'rename(\'a\', \'b\');',
			'$this->prebuild(); ',
		] as $statement) {
			$this->assertEquals([], $this->getBreaches($name, str_replace($run, $statement, $script), $markdown), $statement.' ne détruit rien');
		}

		$this->assertEquals(['constante illisible : IRREVERSIBLE must be NULL or a string between single quotes'], $this->getBreaches($name, str_replace($class, $class.'	const IRREVERSIBLE = "x";'."\n", $script), $markdown), 'la lecture de Mycelium refuse des guillemets, la sentinelle aussi');

		foreach([
			'ALTER TABLE t ADD COLUMN c int NOT NULL' => 'c int NOT NULL',
			'ALTER TABLE t ADD c int not null, ALGORITHM=INSTANT' => 'c int not null',
			'ALTER TABLE t ADD COLUMN a int DEFAULT 0, ADD COLUMN b enum(\\\'x\\\',\\\'y\\\') NOT NULL' => 'b enum(\'x\',\'y\') NOT NULL',
		] as $query => $definition) {
			$this->assertEquals(['ADD COLUMN NOT NULL sans DEFAULT : '.$definition], $this->getBreaches($name, str_replace($run, '\data\SchemaLib::exec(\''.$query.'\');', $script), $markdown), $query);
		}

		$this->assertEquals(['ADD COLUMN NOT NULL sans DEFAULT : int NOT NULL'], $this->getBreaches($name, str_replace($run, '$c = \'c\'; \data\SchemaLib::exec("ALTER TABLE t ADD COLUMN {$c} int NOT NULL");', $script), $markdown), 'une interpolation ne coupe pas l\'instruction');
		$this->assertEquals(['ADD COLUMN NOT NULL sans DEFAULT : c int NOT NULL COMMENT \'par default\''], $this->getBreaches($name, str_replace($run, '\data\SchemaLib::exec(\'ALTER TABLE t ADD c int NOT NULL COMMENT \\\'par default\\\'\');', $script), $markdown), 'le mot dans un commentaire SQL n\'est pas une valeur par défaut');
		$this->assertEquals(['ADD COLUMN NOT NULL sans DEFAULT : ` ` int NOT NULL'], $this->getBreaches($name, str_replace($run, '$c = \'c\'; \data\SchemaLib::exec(\'ALTER TABLE \'.$c.\' ADD COLUMN `\'.$c.\'` int NOT NULL, ALGORITHM=INSTANT\');', $script), $markdown), 'la requête se lit à travers ses concaténations');

		foreach([
			'ALTER TABLE t ADD COLUMN c int NOT NULL DEFAULT 0',
			'ALTER TABLE t ADD COLUMN c int NULL, ALGORITHM=INSTANT',
			'ALTER TABLE t ADD COLUMN c int',
			'ALTER TABLE t ADD INDEX i (c), ALGORITHM=INPLACE',
			'ALTER TABLE t ADD UNIQUE INDEX i (c)',
			'ALTER TABLE t ADD COLUMN a int DEFAULT 0, ADD INDEX i (a)',
			'ALTER TABLE t ADD COLUMN id int NOT NULL AUTO_INCREMENT',
			'ALTER TABLE t ADD  CONSTRAINT x CHECK (a IS NOT NULL)',
			'ALTER TABLE t ADD COLUMN c int GENERATED ALWAYS AS (a) NOT NULL',
			'ALTER TABLE t MODIFY COLUMN c int NOT NULL',
		] as $query) {
			$this->assertEquals([], $this->getBreaches($name, str_replace($run, '\data\SchemaLib::exec(\''.$query.'\');', $script), $markdown), $query);
		}

		$this->assertEquals([], $this->getBreaches($name, str_replace($run, '$a = \'ADD COLUMN c int\'; $b = \'x NOT NULL\';', $script), $markdown), 'deux instructions ne se lisent pas comme une seule');

		$dated = '2026-11-10-exemple';
		$markdownDated = str_replace($name, $dated, $markdown);

		$this->assertEquals([], $this->getBreaches($dated, $script, $markdownDated), 'un .md de script daté de la règle passe');
		$this->assertEquals([], $this->getBreaches($name, $script, "## ⚠️ Irréversible\n\n- Pas avant : 2026-11-02 00:00\n\n".$markdown), 'un .md antérieur reste tel quel');
		$this->assertEquals(['.md qui redit IRREVERSIBLE, à porter par la constante'], $this->getBreaches($dated, $script, "## ⚠️ Irréversible\n\nx\n\n".$markdownDated));
		$this->assertEquals(['.md qui redit NOT_BEFORE, à porter par la constante'], $this->getBreaches($dated, $script, "- Pas avant : 2026-11-11 00:00\n\n".$markdownDated));
		$this->assertEquals([], $this->getBreaches($dated, $script, "Rien d'irréversible ici.\n\n".$markdownDated), 'une phrase qui en parle ne redit pas la constante');

		$stepScript = "## Étape 1 · La colonne\n\n- Nature : script\n\n";
		$stepConfigure = "## Étape 2 · La reprise\n\n- Nature : configure\n- Route : user/configure/exempleAi\n- Serveurs : production, dev\n- Moment : après le code\n- Pas avant : 2026-11-26 00:00\n- Écrit : non\n- Attendu : fin\n";
		$stepped = "# 2026-11-25 · Exemple\n\nUne colonne, puis sa reprise.\n\n";

		$this->assertEquals([], $this->getBreaches($dated, $script, $stepped.$stepScript.$stepConfigure), 'un .md à étapes joue son script par une étape script, et la fenêtre d\'une autre étape ne redit pas NOT_BEFORE');
		$this->assertEquals(['.md à étapes sans étape script'], $this->getBreaches($dated, $script, $stepped.str_replace('## Étape 2', '## Étape 1', $stepConfigure)));

		$directories = ['migration', 'accounting/training/migration', 'main/main/migration'];

		$this->assertEquals([], $this->getPlacementBreaches('migration/a.php', $directories));
		$this->assertEquals([], $this->getPlacementBreaches('accounting/training/migration/a.php', $directories));
		$this->assertEquals([], $this->getPlacementBreaches('main/main/migration/a.php', $directories), 'le migration/ d\'un package publié se joue et se publie avec lui');
		$this->assertEquals(['dossier que data/upgrade ne lit pas, le script ne serait jamais joué'], $this->getPlacementBreaches('accounting/nonPackage/migration/a.php', $directories));
		$this->assertEquals(['dossier que data/upgrade ne lit pas, le script ne serait jamais joué'], $this->getPlacementBreaches('migration/archive/a.php', $directories), 'un sous-dossier de migration/ n\'est pas lu');
		$this->assertTrue($this->isMigrationScript('migration/archive/a.php'));
		$this->assertTrue($this->isMigrationScript('accounting/training/migration/a.php'));
		$this->assertFalse($this->isMigrationScript('internal/data/lib/Migrate.l.php'));
		$this->assertFalse($this->isMigrationScript('internal/migration/lib/History.l.php'), 'le package migration n\'est pas un dossier de scripts');
		$this->assertTrue($this->isMigrationScript('internal/migration/migration/a.php'));
		$this->assertTrue($this->isMigrationScript('internal/migration/x.php'), 'un .php posé à la racine du package migration reste un script mal rangé');
		$this->assertTrue($this->isMigrationScript('production/migration/x.php'));
		$this->assertEquals(['dossier que data/upgrade ne lit pas, le script ne serait jamais joué'], $this->getPlacementBreaches('internal/migration/x.php', $directories));
		$this->assertEquals(['dossier que data/upgrade ne lit pas, le script ne serait jamais joué'], $this->getPlacementBreaches('production/migration/x.php', $directories));

		$tables = ['quotation', 'quotationCollect', 'aid'];

		$this->assertEquals(['quotationCollect' => 2], $this->getPrivateTableSites('<?php'."\n".'$query = \'SELECT 1 FROM `\'.$base.\'`.`quotationCollect`\';', $tables));
		$this->assertEquals(['aid' => 2], $this->getPrivateTableSites('<?php'."\n".'const T = [[\'aid\', \'plant\']];', $tables));
		$this->assertEquals([], $this->getPrivateTableSites('<?php'."\n".'// quotation en commentaire'."\n".'$aid = 1; $a = \'plantForecast\';', $tables), 'ni un commentaire, ni une variable, ni un autre mot');

		$entities = ['structure\Feature', 'user\User'];
		$md = fn(string $header) => '# Titre'."\n\n".$header."\n";

		$this->assertTrue($this->isScriptMissing('2026-11-20-a', $md('- Base : commune'."\n".'- Entités : `structure\Feature`'), FALSE, '2026-11-20', $entities));
		$this->assertTrue($this->isScriptMissing('2026-11-20-a', $md('- Base : commune'."\n".'- Entités : `autre\Chose`, `user\User` (colonne `x`)'), FALSE, '2026-11-20', $entities), 'une entité commune parmi d\'autres');
		$this->assertFalse($this->isScriptMissing('2026-11-20-a', $md('- Entités : `structure\Feature`'), TRUE, '2026-11-20', $entities), 'il a son script');
		$this->assertFalse($this->isScriptMissing('2026-11-19-a', $md('- Entités : `structure\Feature`'), FALSE, '2026-11-20', $entities), 'antérieur à la bascule, gelé');
		$this->assertFalse($this->isScriptMissing('2026-11-20-a', $md('- Entités : aucune'), FALSE, '2026-11-20', $entities));
		$this->assertFalse($this->isScriptMissing('2026-11-20-a', $md('- Entités : aucune. Le script écrit par `structure\Feature`'), FALSE, '2026-11-20', $entities), 'aucune entité déclarée, même citée ensuite');
		$this->assertTrue($this->isScriptMissing('2026-11-20-a', $md('- Entité : `structure\Feature`'), FALSE, '2026-11-20', $entities), 'au singulier aussi');
		$this->assertTrue($this->isScriptMissing('2026-11-20-a', $md('Entités : `structure\Feature`'), FALSE, '2026-11-20', $entities), 'sans son tiret, comme la porte du push la lit');
		$this->assertFalse($this->isScriptMissing('2026-11-20-a', $md('- Entités : Aucune. Reprise de données par `structure\Feature`'), FALSE, '2026-11-20', $entities), 'la capitale ne change pas le sens');
		$this->assertFalse($this->isScriptMissing('2026-11-20-a', $md('- Entités : `series\Task`'), FALSE, '2026-11-20', $entities), 'une entité de structure_<id> va en doNN');
		$this->assertFalse($this->isScriptMissing('2026-11-20-a', $md('- Base : commune (`dev_ouvretaferme`), en développement seulement'."\n".'- Entités : `structure\Feature`'), FALSE, '2026-11-20', $entities), 'rien à jouer en production');

		$reading = 'return \data\SchemaLib::hasColumn($this->getBases()[0], \'userUser\', \'status\');';

		foreach([
			'\data\SchemaLib::exec(\'SELECT 1\'); ' => '::exec(',
			'\user\User::model()->pdo()->query(\'SELECT 1\'); ' => '->query(',
			'\structure\StructureLib::connectDatabase(); ' => '::connectDatabase(',
			'new \ModuleAdministration(\'user\User\')->init(); ' => '->init(',
			'\user\User::model()->update(new \user\User(), []); ' => '->update(',
			'echo 1; ' => 'echo',
			'file_put_contents(\'a\', \'b\'); ' => 'file_put_contents',
			'\user\User::model()->pdo()->selectUnique(\'DELETE FROM t\'); ' => 'DELETE ',
			'\user\User::model()->pdo()->selectUnique(\'ALTER TABLE t\'); ' => 'ALTER ',
			'\user\User::model()->pdo()->selectUnique(\'delete from t\'); ' => 'delete ',
			'exit; ' => 'exit',
			'\structure\StructureLib::load(); ' => '::load(',
			'\structure\StructureLib::runAll(); ' => '::runAll(',
		] as $statement => $found) {
			$this->assertEquals(['check() ne se contente pas de lire : '.$found], $this->getBreaches($name, str_replace($reading, $statement.$reading, $script), $markdown), $statement);
		}

		$this->assertEquals(['check() ne se contente pas de lire : ->run(', 'check() ne se contente pas de lire : ->init('], $this->getBreaches($name, str_replace($reading, '$this->run(); '.$reading, $script), $markdown), 'run() appelé depuis check() se lit avec ce qu\'il fait');

		$showCreate = '$create = \user\User::model()->pdo()->select(\'SHOW CREATE TABLE `user`\')->fetch()[\'Create Table\']; ';
		$this->assertEquals([], $this->getBreaches($name, str_replace($reading, $showCreate.$reading, $script), $markdown), 'SHOW CREATE TABLE lit');
		$this->assertEquals(['check() ne se contente pas de lire : CREATE '], $this->getBreaches($name, str_replace($reading, '\user\User::model()->pdo()->exec_(\'CREATE TABLE `user`\'); '.$reading, $script), $markdown), 'CREATE TABLE écrit');

		$this->assertEquals(['un constructeur, joué dès le require'], $this->getBreaches($name, str_replace('	public function check()', '	public function __construct() {}'."\n".'	public function check()', $script), $markdown));
		$this->assertEquals(['sans check() ou sans run(), une erreur que le try de la lecture n\'attrape pas'], $this->getBreaches($name, str_replace('	public function run(): void { new \ModuleAdministration(\'user\User\')->init(); }'."\n", '', $script), $markdown));

		foreach(['self', 'static'] as $call) {
			$this->assertEquals(['check() ne se contente pas de lire : ->update('], $this->getBreaches($name, str_replace(
				$reading.' }',
				'return '.$call.'::read(); }'."\n".'	private static function read(): bool { \user\User::model()->update(new \user\User(), []); return TRUE; }',
				$script
			), $markdown), $call.':: se suit comme $this->');
		}

		$this->assertEquals(['check() ne se contente pas de lire : ->update('], $this->getBreaches($name, str_replace(
			$reading.' }',
			'return $this->read(); }'."\n".'	private function read(): bool { \user\User::model()->update(new \user\User(), []); return TRUE; }',
			$script
		), $markdown), 'une méthode que check() appelle se lit aussi');

		$this->assertEquals([], $this->getBreaches($name, str_replace(
			$reading.' }',
			'// on ne fait pas d\'UPDATE ici'."\n".'		return $this->read(); }'."\n".'	private function read(): bool { return TRUE; }'."\n".'	private function write(): void { \data\SchemaLib::exec(\'ALTER TABLE t\'); }',
			$script
		), $markdown), 'ni un commentaire ni une méthode que check() n\'appelle pas');

		$byColumns = '2026-11-29-exemple';
		$markdownByColumns = str_replace($name, $byColumns, $markdown);

		$this->assertEquals([], $this->getBreaches($byColumns, $script, $markdownByColumns), 'le script conforme daté de la règle passe');

		$dropByName = '\data\SchemaLib::exec(\'ALTER TABLE t DROP INDEX t_index_0, ALGORITHM=INPLACE, LOCK=NONE\');';

		foreach([
			$dropByName => ['DROP INDEX'],
			'\data\SchemaLib::exec(\'ALTER TABLE `t` DROP INDEX `\'.self::INDEX.\'`\');' => ['DROP INDEX'],
			'foreach(self::INDEXES as $index) { if(\data\SchemaLib::hasIndex($base, \'t\', $index)) { \data\SchemaLib::exec(\'ALTER TABLE `t` DROP INDEX `\'.$index.\'`\'); } }' => ['DROP INDEX'],
			'\data\SchemaLib::exec(\'alter table t drop  key i\');' => ['DROP KEY'],
			'\data\SchemaLib::exec(\'DROP INDEX i ON t\');' => ['DROP INDEX'],
			'\data\SchemaLib::exec(\'ALTER TABLE t DROP INDEX i, DROP KEY j\');' => ['DROP INDEX', 'DROP KEY'],
			'// \data\SchemaLib::getIndexes($base, \'t\')'."\n\t\t".$dropByName => ['DROP INDEX'],
			'$this->getIndexes($base); '.$dropByName => ['DROP INDEX'],
			'\user\User::model()->pdo()->manager->dropIndex(\'b\', \'t\', \'index_1\');' => ['dropIndex('],
			'\user\User::model()->pdo()->manager->dropIndexes(\'b\', \'t\', [\'index_1\']);' => ['dropIndexes('],
			'$this->getBases(); // ->dropIndex( cité'."\n\t\t".$dropByName => ['DROP INDEX'],
		] as $statement => $forms) {
			$this->assertEquals(array_map(fn(string $form) => 'retire un index sans le lire par SchemaLib::getIndexes() : '.$form, $forms), $this->getBreaches($byColumns, str_replace($run, $statement, $script), $markdownByColumns), $statement);
		}

		foreach([
			'foreach(\data\SchemaLib::getIndexes($base, \'t\') as $index => $columns) { if($columns === [\'c\']) { \data\SchemaLib::exec(\'ALTER TABLE `t` DROP INDEX `\'.$index.\'`\'); } }',
			'\data\SchemaLib::exec(\'ALTER TABLE t DROP PRIMARY KEY, DROP FOREIGN KEY f\');',
			'\data\SchemaLib::exec(\'ALTER TABLE t ADD INDEX i (c), RENAME INDEX a TO b\');',
		] as $statement) {
			$this->assertEquals([], $this->getBreaches($byColumns, str_replace($run, $statement, $script), $markdownByColumns), $statement.' ne retire aucun index par son nom');
		}

		$this->assertEquals([], $this->getBreaches($name, str_replace($run, $dropByName, $script), $markdown), 'un script antérieur à la règle reste tel quel');

		$selection = '\user\User::model()->select(\user\User::getSelection())->whereId(1)->get()->empty()';
		$selectionRead = ['check() lit la sélection complète d\'un module : getSelection()'];

		foreach([
			'return '.$selection.'; }' => 'dans check()',
			'return \structure\Member::model()->select([\'id\', \'user\' => \user\User::getSelection()])->whereId(1)->get()->empty(); }' => 'dans une sélection imbriquée',
			'return $this->read(); }'."\n".'	private function read(): bool { return '.$selection.'; }' => 'par une méthode que check() appelle',
			'return static::read(); }'."\n".'	private static function read(): bool { return '.$selection.'; }' => 'par static::',
		] as $statement => $case) {
			$this->assertEquals($selectionRead, $this->getBreaches($byColumns, str_replace($reading.' }', $statement, $script), $markdownByColumns), $case);
		}

		foreach([
			'if(\data\SchemaLib::hasColumn($this->getBases()[0], \'userUser\', \'status\') === FALSE) { return FALSE; } return \user\User::model()->select([\'id\', \'status\'])->whereStatus(\'closed\')->get()->empty(); }' => 'des colonnes nommées, gardées par hasColumn()',
			'// sans \user\User::getSelection()'."\n\t\t".$reading.' }' => 'un commentaire',
			$reading.' }'."\n".'	private function read(): bool { return '.$selection.'; }' => 'une méthode que check() n\'appelle pas',
		] as $statement => $case) {
			$this->assertEquals([], $this->getBreaches($byColumns, str_replace($reading.' }', $statement, $script), $markdownByColumns), $case);
		}

		$this->assertEquals([], $this->getBreaches($byColumns, str_replace($run, $selection.';', $script), $markdownByColumns), 'un run() antérieur à sa règle reste tel quel');
		$this->assertEquals([], $this->getBreaches($name, str_replace($reading.' }', 'return '.$selection.'; }', $script), $markdown), 'un check() antérieur à la règle reste tel quel');

		$runByColumns = '2026-12-09-exemple';
		$markdownRunByColumns = str_replace($name, $runByColumns, $markdown);
		$selectionRun = ['run() lit la sélection complète d\'un module : getSelection()'];

		$this->assertEquals([], $this->getBreaches($runByColumns, $script, $markdownRunByColumns), 'le script conforme daté de la règle de run() passe');

		foreach([
			$selection.';' => 'dans run()',
			'\structure\Member::model()->select([\'id\', \'user\' => \user\User::getSelection()])->whereId(1)->get();' => 'dans une sélection imbriquée',
			'$this->resume(); }'."\n".'	private function resume(): void { '.$selection.';' => 'par une méthode que run() appelle',
			'self::resume(); }'."\n".'	private static function resume(): void { $this->read(); }'."\n".'	private function read(): void { '.$selection.';' => 'de proche en proche',
		] as $statement => $case) {
			$this->assertEquals($selectionRun, $this->getBreaches($runByColumns, str_replace($run, $statement, $script), $markdownRunByColumns), $case);
		}

		foreach([
			'\user\User::model()->select([\'id\', \'status\'])->whereStatus(\'closed\')->getCollection();' => 'des colonnes nommées',
			'// sans \user\User::getSelection()'."\n\t\t".$run => 'un commentaire',
			$run.' }'."\n".'	private function resume(): void { '.$selection.';' => 'une méthode que run() n\'appelle pas',
		] as $statement => $case) {
			$this->assertEquals([], $this->getBreaches($runByColumns, str_replace($run, $statement, $script), $markdownRunByColumns), $case);
		}

		$this->assertEquals(array_merge($selectionRead, $selectionRun), $this->getBreaches($runByColumns, str_replace([$reading.' }', $run], ['return '.$selection.'; }', $selection.';'], $script), $markdownRunByColumns), 'check() et run() se jugent chacun');

		$libRead = '\company\PlanLib::getLastByType(\company\Plan::GENERAL)->empty()';

		$this->assertEquals(['check() appelle une Lib de module : \company\PlanLib::getLastByType()'], $this->getBreaches($byColumns, str_replace($reading.' }', 'return '.$libRead.'; }', $script), $markdownByColumns), 'une Lib dans check()');
		$this->assertEquals(['run() appelle une Lib de module : \company\PlanLib::getLastByType()'], $this->getBreaches($runByColumns, str_replace($run, '$this->resume(); }'."\n".'	private function resume(): void { '.$libRead.';', $script), $markdownRunByColumns), 'une Lib par une méthode que run() appelle');
		$this->assertEquals(['run() appelle une Lib de module : \payment\MethodLib::update()'], $this->getBreaches($runByColumns, str_replace($run, '\payment\MethodLib::update(new \payment\Method([\'id\' => 1]), [\'status\']);', $script), $markdownRunByColumns), 'une écriture que le Lib surcharge');

		foreach([
			'\company\GenericAccountLib::update(new \company\GenericAccount([\'id\' => 1]), [\'description\']);' => 'une écriture générée',
			'\reference\PhytoUsageLib::getCropKey(\'Carotte\');' => 'une méthode de LIB_PERMISES',
			'// \company\PlanLib::getLastByType()'."\n\t\t".$run => 'un commentaire',
			'\data\SchemaLib::hasColumn($this->getBases()[0], \'userUser\', \'status\');' => 'une Lib de \data\\',
		] as $statement => $case) {
			$this->assertEquals([], $this->getBreaches($runByColumns, str_replace($run, $statement, $script), $markdownRunByColumns), $case);
		}

		$this->assertEquals([], $this->getBreaches($name, str_replace($reading.' }', 'return '.$libRead.'; }', $script), $markdown), 'un check() antérieur à la règle garde sa Lib');
		$this->assertEquals([], $this->getBreaches($byColumns, str_replace($run, $libRead.';', $script), $markdownByColumns), 'un run() antérieur à sa règle garde sa Lib');

		$create = self::LIB_PERMISES['payment\MethodLib::create'];

		$this->assertEquals([], $this->getPermittedBreaches(['payment\MethodLib::create' => $create]), 'une exception qui déclare ses appels passe');
		$this->assertEquals(['payment\MethodLib::create appelle payment\MethodLib::prepareCardProvider, que sa déclaration ne nomme pas'], $this->getPermittedBreaches(['payment\MethodLib::create' => ['appels' => array_values(array_diff($create['appels'], ['payment\MethodLib::prepareCardProvider']))] + $create]), 'un appel de plus');
		$this->assertEquals(['payment\MethodLib::create n\'appelle plus payment\MethodLib::getById, que sa déclaration nomme'], $this->getPermittedBreaches(['payment\MethodLib::create' => ['appels' => array_merge($create['appels'], ['payment\MethodLib::getById'])] + $create]), 'un appel déclaré que le corps ne fait plus');
		$this->assertEquals(['company\PlanLib::getLastByType lit la sélection complète d\'un module : getSelection() dans company\PlanLib::getLastByType'], $this->getPermittedBreaches(['company\PlanLib::getLastByType' => ['appels' => ['company\PlanLib::getCache'], 'raison' => '']]), 'une exception qui lit la sélection complète');
		$this->assertEquals(['company\GenericAccountLib::applySearch lit la sélection complète d\'un module : getSelection() dans company\PlanLib::getLastByType'], $this->getPermittedBreaches(['company\GenericAccountLib::applySearch' => ['appels' => ['company\PlanLib::getLastByType'], 'raison' => '']]), 'une lecture complète atteinte de proche en proche, par une Lib de module');
		$this->assertEquals([], $this->getPermittedBreaches(['proof\EmailLib::trace' => ['appels' => ['company\ProofEmailHistoryLib::trace', 'dev\ErrorPhpLib::handleException', 'proof\EmailLib::getValue'], 'raison' => '']]), 'au même rang, le journal d\'erreur de \dev\ n\'est pas suivi');
		$this->assertEquals(['payment\MethodLib::create : corps changé depuis sa raison, empreinte '.$create['empreinte'].' et non 000000000000'], $this->getPermittedBreaches(['payment\MethodLib::create' => ['empreinte' => '000000000000'] + $create]), 'un corps changé, appels identiques');
		$this->assertEquals(['check', 'run', 'match'], array_keys($this->getMethods('<?php'."\n".'return new class extends \data\UpgradeLib {'."\n".'	public function check(): bool { return TRUE; }'."\n".'	public function run(): void { $this->match(); }'."\n".'	private function match(): void { \company\PlanLib::getLastByType(\'general\'); }'."\n".'};'."\n")), 'une méthode du script au nom d\'un mot réservé se lit');
		$this->assertEquals(['match', 'list'], array_keys($this->readClass('<?php class MotLib { public static function match() { return 1; } public static function list() { return 2; } }', 'MotLib')['methods']), 'une méthode au nom d\'un mot réservé se lit');
		$file = 'commercialisation/payment/test/'.self::LIB_PERMISES_FICHIER;
		$permis = ['appels' => [], 'raison' => 'décor'];
		$this->assertEquals([['payment\PaymentLib::lire' => $permis], []], $this->readLibPermises($file, json_encode(['payment\PaymentLib::lire' => $permis]), []), 'un package déclare sa Lib');
		$this->assertEquals([[], [$file.' : company\PlanLib::lire n\'est pas une Lib de payment, que seul son package déclare']], $this->readLibPermises($file, json_encode(['company\PlanLib::lire' => $permis]), []), 'un package déclare la Lib d\'un autre');
		$this->assertEquals([self::LIB_PERMISES, [$file.' : payment\MethodLib::create déjà déclarée']], $this->readLibPermises($file, json_encode(['payment\MethodLib::create' => $permis]), self::LIB_PERMISES), 'une méthode déclarée deux fois');
		$this->assertEquals([[], [$file.' : payment\PaymentLib::lire sans appels ou sans raison']], $this->readLibPermises($file, json_encode(['payment\PaymentLib::lire' => ['raison' => '']]), []), 'une entrée sans appels');
		$this->assertEquals([[], [$file.' : JSON illisible']], $this->readLibPermises($file, '{', []), 'un fichier illisible');
		$this->assertEquals([[], ['commercialisation/payment/migration/'.self::LIB_PERMISES_FICHIER.' : hors du dossier test/ de son package, la sentinelle ne le lit pas']], $this->readLibPermises('commercialisation/payment/migration/'.self::LIB_PERMISES_FICHIER, '{}', []), 'un fichier hors de test/');
		$this->assertEquals(['payment\MethodLib::absente : méthode introuvable dans son .l.php, l\'exception se retire'],$this->getPermittedBreaches(['payment\MethodLib::absente' => ['appels' => [], 'raison' => '']]), 'une exception dont la méthode a disparu');

	}

	/**
	 * Les chaînes d'un script, instruction par instruction et concaténations recollées : une requête se lit
	 * d'un bloc, sans déborder sur la suivante, et ni un commentaire ni un nom de variable n'y entre.
	 *
	 * @return string[]
	 */
	private function getStatements(string $script): array {

		$statements = [];
		$current = '';
		$interpolation = 0;

		foreach(token_get_all($script) as $token) {

			[$type, $text] = is_array($token) ? [$token[0], $token[1]] : [NULL, $token];

			if($type === T_CURLY_OPEN or $type === T_DOLLAR_OPEN_CURLY_BRACES) {
				$interpolation++;
			} else if($interpolation > 0 and $text === '}') {
				$interpolation--;
			} else if($type === NULL and in_array($text, [';', '{', '}'], TRUE)) {
				$statements[] = $current;
				$current = '';
			} else if($type === T_CONSTANT_ENCAPSED_STRING) {
				$current .= stripslashes(substr($text, 1, -1));
			} else if($type === T_ENCAPSED_AND_WHITESPACE) {
				$current .= $text;
			} else if($type !== NULL and $type !== T_WHITESPACE) {
				$current .= ' ';
			}

		}

		$statements[] = $current;

		return $statements;

	}

	/**
	 * Les formes par lesquelles un script change le schéma : les instructions SQL de ses chaines, quelle que soit
	 * leur casse, MySQL lisant `alter table` comme `ALTER TABLE`, et les appels du cadriciel dans son code, hors
	 * commentaires et hors chaines. Plus large que le schéma seul (`CREATE TEMPORARY TABLE`, le mot `drop` ou
	 * `rename` dans un message) : un script borné qui en porte une se relit, et s'écrit autrement.
	 *
	 * @return string[]
	 */
	private function getSchemaForms(string $script): array {

		$forms = [];

		if(preg_match_all('/\b(ALTER\s+TABLE|CREATE|DROP|RENAME)\b/i', implode(' ', $this->getStatements($script)), $matches) > 0) {
			$forms = array_values(array_unique(array_map(fn(string $verb) => strtoupper(preg_replace('/\s+/', ' ', $verb)), $matches[1])));
		}

		$code = $this->getCode($script);

		foreach(['->init(' => '/->\s*init\s*\(/', 'rebuild(' => '/\brebuild\s*\(/', 'dropTable(' => '/\bdropTable\s*\(/', 'createTable(' => '/\bcreateTable\s*\(/', 'createDatabase(' => '/\bcreateDatabase\s*\(/', 'dropDatabase(' => '/\bdropDatabase\s*\(/', 'UpgradeFloorLib' => '/\bUpgradeFloorLib\b/'] as $form => $pattern) {
			if(preg_match($pattern, $code) === 1) {
				$forms[] = $form;
			}
		}

		return $forms;

	}

	/**
	 * Le code du script hors de ses commentaires et de ses chaines.
	 */
	private function getCode(string $script): string {

		$code = '';

		foreach(token_get_all($script) as $token) {

			if(is_array($token) and in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], TRUE)) {
				continue;
			}

			$code .= is_array($token) ? $token[1] : $token;

		}

		return $code;

	}

	/**
	 * Ce qu'un script détruit ou renomme d'après son code, hors commentaires. `DROP DEFAULT`, `DROP INDEX` et leurs
	 * voisins ne perdent aucune donnée, un index se repose et une valeur par défaut se redéclare. Le `CHANGE` se lit
	 * en capitales, le mot courant vivant dans les messages, et seulement s'il change le nom de la colonne.
	 *
	 * @return string[]
	 */
	private function getDestructive(string $script): array {

		$strings = implode(' ', $this->getStatements($script));

		preg_match_all('/\bDROP\s++(?!DEFAULT\b|INDEX\b|KEY\b|PRIMARY\b|FOREIGN\b|CHECK\b|CONSTRAINT\b)\S*|\bRENAME\s++(?!INDEX\b|KEY\b)\S*|\bTRUNCATE\s++\S*/i', $strings, $matches);

		$found = array_map(fn(string $match) => rtrim(preg_replace('/\s+/', ' ', $match), ','), $matches[0]);

		preg_match_all('/\bCHANGE\s++((?:COLUMN\s++)?)(\S+)\s++(\S+)/', $strings, $changes, PREG_SET_ORDER);

		foreach($changes as [, $column, $from, $to]) {

			if($from !== $to) {
				$found[] = 'CHANGE '.$column.$from.' '.$to;
			}

		}

		preg_match_all('/\b(rebuild|dropTable|dropDatabase)\s*\(/', $this->getCode($script), $calls);

		foreach(array_unique($calls[1]) as $call) {
			$found[] = $call.'(';
		}

		return $found;

	}

	/**
	 * Les colonnes ajoutées `NOT NULL` sans `DEFAULT`. `AUTO_INCREMENT` et une colonne générée s'en passent, MySQL
	 * fournit la valeur. Le mot `DEFAULT` ne se cherche pas dans un commentaire ni dans un nom entre accents.
	 *
	 * @return string[]
	 */
	private function getNotNullWithoutDefault(string $script): array {

		$found = [];

		foreach($this->getStatements($script) as $statement) {

			preg_match_all('/\bADD\s++(?:COLUMN\s++)?(?!(?:INDEX|KEY|UNIQUE|PRIMARY|FOREIGN|FULLTEXT|SPATIAL|CONSTRAINT|CHECK|PARTITION)\b)/i', $statement, $matches, PREG_OFFSET_CAPTURE);

			foreach($matches[0] as [$match, $offset]) {

				$clause = $this->getClause(substr($statement, $offset + strlen($match)));

				if(
					preg_match('/\bNOT\s+NULL\b/i', $clause) === 1 and
					preg_match('/\b(?:DEFAULT|AUTO_INCREMENT|GENERATED)\b/i', preg_replace('/\'[^\']*\'|`[^`]*`/', '', $clause)) === 0
				) {
					$found[] = trim($clause);
				}

			}

		}

		return $found;

	}

	/**
	 * Le début de `$sql` jusqu'à la première virgule qui n'est ni dans des parenthèses ni dans une valeur.
	 */
	private function getClause(string $sql): string {

		$depth = 0;
		$quoted = FALSE;

		for($i = 0; $i < strlen($sql); $i++) {

			$character = $sql[$i];

			if($character === '\'') {
				$quoted = ($quoted === FALSE);
			} else if($quoted === FALSE and $character === '(') {
				$depth++;
			} else if($quoted === FALSE and $character === ')') {
				$depth--;
			} else if($quoted === FALSE and $depth === 0 and $character === ',') {
				return substr($sql, 0, $i);
			}

		}

		return $sql;

	}

	/**
	 * Le dossier d'un script comparé à ceux que `data/upgrade` lit.
	 *
	 * @param string[] $directories
	 * @return string[]
	 */
	private function getPlacementBreaches(string $file, array $directories): array {

		$directory = dirname($file);

		if($directory === 'migration') {
			return [];
		}

		$breaches = [];

		if(in_array($directory, $directories, TRUE) === FALSE) {
			$breaches[] = 'dossier que data/upgrade ne lit pas, le script ne serait jamais joué';
		}

		return $breaches;

	}

	/**
	 * @return string[]
	 */
	private function getPlayedDirectories(): array {

		return array_map(fn(string $directory) => substr($directory, strlen(LIME_DIRECTORY) + 1), \data\UpgradeLib::getDirectories());

	}

	/**
	 * Les tables que déclarent les `.m.php` privés à l'export.
	 *
	 * @return string[]
	 */
	private function getPrivateTables(): array {

		$tables = [];

		foreach(\dev\SentinelLib::getFiles('.m.php') as $file => $path) {

			if(
				\main\MainSetting::isExportPrivate($file) and
				preg_match('/protected string \$table = \'([A-Za-z0-9_]+)\'/', file_get_contents($path), $match) === 1
			) {
				$tables[] = $match[1];
			}

		}

		return $tables;

	}

	/**
	 * Les tables de `$tables` citées comme un mot entier dans une chaîne du script, avec la ligne de la première.
	 *
	 * @param string[] $tables
	 * @return array<string, int>
	 */
	private function getPrivateTableSites(string $script, array $tables): array {

		$sites = [];

		foreach(token_get_all($script) as $token) {

			if(is_array($token) === FALSE or in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], TRUE) === FALSE) {
				continue;
			}

			preg_match_all('/[A-Za-z_][A-Za-z0-9_]*/', $token[1], $matches);

			foreach(array_intersect($matches[0], $tables) as $table) {
				$sites[$table] ??= $token[2];
			}

		}

		return $sites;

	}

	/**
	 * Les fichiers de `migration/` datés à partir de `$from` qui devraient avoir un script et n'en ont pas.
	 *
	 * @return string[]
	 */
	private function getMissingScripts(string $from): array {

		$scripts = array_map(fn(string $file) => basename($file, '.php'), array_keys($this->getScriptFiles()));
		$entities = array_map(fn(string $file) => preg_replace('#^[^/]+/([^/]+)/module/([A-Za-z0-9]+)\.m\.php$#', '$1\\\\$2', $file), array_keys(SchemaLib::getCommonModels()));

		$found = [];

		foreach($this->getMigrationFiles('.md') as $file => $path) {

			$name = basename($file, '.md');

			if($file !== 'migration/README.md' and $this->isScriptMissing($name, file_get_contents($path), in_array($name, $scripts, TRUE), $from, $entities)) {
				$found[] = $file;
			}

		}

		return $found;

	}

	/**
	 * Un fichier en développement seulement n'a rien à jouer ailleurs, donc rien pour un script.
	 *
	 * @param string[] $entities les entités de la base commune, en `package\Module`
	 */
	private function isScriptMissing(string $name, string $markdown, bool $hasScript, string $from, array $entities): bool {

		if(
			$hasScript or
			strcmp(substr($name, 0, 10), $from) < 0 or
			preg_match('/^- Base :.*en développement seulement/mu', $markdown) === 1 or
			preg_match('/^(?:- )?Entités? :(.*)$/mu', $markdown, $match) !== 1 or
			str_starts_with(mb_strtolower(trim($match[1])), 'aucune')
		) {
			return FALSE;
		}

		preg_match_all('/[a-z][A-Za-z0-9]*\\\\[A-Z][A-Za-z0-9]*/', $match[1], $named);

		return array_intersect($named[0], $entities) !== [];

	}

	/**
	 * Le code de la classe du script hors de ses commentaires, par méthode. Rend NULL quand du code suit la
	 * classe : `require` le jouerait à chaque lecture, y compris à distance.
	 *
	 * @return array<string, string>|null
	 */
	private function getMethods(string $script): ?array {

		$methods = [];
		$method = NULL;
		$next = FALSE;
		$depth = 0;
		$closed = FALSE;

		foreach(token_get_all($script) as $token) {

			[$type, $text] = is_array($token) ? [$token[0], $token[1]] : [NULL, $token];

			if(in_array($type, [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE, T_OPEN_TAG], TRUE)) {
				continue;
			}

			if($closed and $text !== ';' and $type !== T_CLOSE_TAG) {
				return NULL;
			}

			if($depth === 1 and $type === T_FUNCTION) {
				$next = TRUE;
			} else if($next and $type !== NULL and preg_match('/^[a-z_][a-z0-9_]*$/i', $text) === 1) {
				// Le nom sur le texte du jeton, comme `getFunctionName()` : `match()` ou `list()` ne sort pas sous `T_STRING`.
				$method = $text;
				$methods[$method] = '';
				$next = FALSE;
			}

			if($text === '{' or $type === T_CURLY_OPEN or $type === T_DOLLAR_OPEN_CURLY_BRACES) {
				$depth++;
			} else if($text === '}') {

				$depth--;

				if($depth === 1) {
					$method = NULL;
				} else if($depth === 0) {
					$closed = TRUE;
				}

			}

			if($method !== NULL) {
				$methods[$method] .= $text.' ';
			}

		}

		return $methods;

	}

	/**
	 * Ce que `check()` et les méthodes qu'il appelle font d'autre que lire : `data/upgrade dry=1` et la lecture
	 * `migrations` des agents l'appellent, celle-ci sur la production. Une liste de formes, pas une preuve :
	 * une écriture passée par un Lib, par un appel qu'elle ne nomme pas ou par un nom calculé ne s'y voit
	 * pas, et un script reste relu.
	 *
	 * @param array<string, string> $methods
	 * @return string[]
	 */
	private function getCheckWrites(array $methods): array {

		$code = $this->getCalledCode($methods, 'check');

		// SHOW CREATE TABLE et sa colonne lisent, sous le nom d'une écriture, comme une variable nommée d'après ce qu'elle porte
		$code = preg_replace('/SHOW\s+CREATE\s+TABLE|\'Create Table\'/i', '', $code);

		preg_match_all('/(?:->|::)(?:exec|query|insert|update|delete|run|rebuild|init|connectDatabase|load|runAll|runAccountingAll) \(|\b(?:echo|print|file_put_contents|unlink|exit|die)\b|(?<!\$)\b(?:INSERT|UPDATE|DELETE|ALTER|DROP|CREATE|TRUNCATE|RENAME)\s/i', $code, $matches);

		return array_values(array_unique(array_map(fn(string $found) => str_replace(' (', '(', $found), $matches[0])));

	}

	/**
	 * Le code de la méthode `$from` (`check` ou `run`) et des méthodes du script qu'elle appelle, de proche en
	 * proche, par `$this->`, `self::` ou `static::`, les jetons séparés d'une espace et `->` comme `::` recollés.
	 *
	 * @param array<string, string> $methods
	 */
	private function getCalledCode(array $methods, string $from): string {

		$names = [$from];
		$code = '';

		for($i = 0; $i < count($names); $i++) {

			$body = $methods[$names[$i]] ?? '';
			$code .= $body;

			preg_match_all('/(?:\$this ->|self ::|static ::) ([A-Za-z0-9_]+) \(/', $body, $matches);

			$names = array_values(array_unique(array_merge($names, array_intersect($matches[1], array_keys($methods)))));

		}

		return str_replace(' -> ', '->', str_replace(' :: ', '::', $code));

	}

	/**
	 * Les Libs de module que la méthode `$from` du script atteint, hors `\data\`, hors écriture générée et hors
	 * `LIB_PERMISES` : une Lib lit la sélection complète de son module (`getById()`, `getAll()`), et rien dans le
	 * source du script ne sépare celle-là de celle qui lit par colonnes nommées.
	 *
	 * @param array<string, string> $methods
	 * @return string[]
	 */
	private function getModuleLibCalls(array $methods, string $from): array {

		preg_match_all('/(?<![A-Za-z0-9_\\\\])\\\\?([a-z][A-Za-z0-9]*)\\\\([A-Z][A-Za-z0-9]*Lib)::([A-Za-z0-9_]+) \(/', $this->getCalledCode($methods, $from), $matches, PREG_SET_ORDER);

		$found = [];

		foreach($matches as [, $package, $class, $method]) {

			if(
				$package === 'data' or
				array_key_exists($package.'\\'.$class.'::'.$method, $this->getLibPermises()[0]) or
				$this->isGeneratedWrite($package, $class, $method)
			) {
				continue;
			}

			$found[] = '\\'.$package.'\\'.$class.'::'.$method.'()';

		}

		return array_values(array_unique($found));

	}

	/**
	 * Une écriture que le `.m.php` du module génère (`framework/dev/lib/Module.l.php`, classe `<Module>Crud`) et que
	 * son `.l.php` ne surcharge pas : elle n'écrit que les propriétés de l'élément ou de la liste qu'on lui passe.
	 */
	private function isGeneratedWrite(string $package, string $class, string $method): bool {

		if(in_array($method, ['create', 'update', 'updateCollection', 'delete'], TRUE) === FALSE) {
			return FALSE;
		}

		$lib = $this->getLibClass($package, $class);

		return (
			$lib !== NULL and
			array_key_exists($method, $lib['methods']) === FALSE and
			str_ends_with($lib['parent'] ?? '', 'Crud')
		);

	}

	/**
	 * La classe `$class` du `.l.php` de `$package` : sa classe mère telle que le source l'écrit, et le code de chaque
	 * méthode, jetons séparés d'une espace, sans commentaires, `::` et `->` recollés. NULL sans le fichier ou sans la
	 * classe, comme dans une copie publiée qui n'emporte pas un package fermé.
	 *
	 * @return array{parent: ?string, methods: array<string, string>}|null
	 */
	private function getLibClass(string $package, string $class): ?array {

		static $files = NULL;
		static $classes = [];

		if($files === NULL) {

			$files = [];

			foreach(\dev\SentinelLib::getFiles('.l.php') as $file => $path) {

				if(preg_match('#(?:^|/)([a-z][A-Za-z0-9]*)/lib/([A-Z][A-Za-z0-9]*)\.l\.php$#', $file, $match) === 1) {
					$files[$match[1].'\\'.$match[2]] ??= $path;
				}

			}

		}

		$key = $package.'\\'.$class;

		if(array_key_exists($key, $classes)) {
			return $classes[$key];
		}

		$path = $files[$package.'\\'.preg_replace('/Lib$/', '', $class)] ?? NULL;
		$classes[$key] = ($path === NULL) ? NULL : $this->readClass(file_get_contents($path), $class);

		return $classes[$key];

	}

	/**
	 * @return array{parent: ?string, methods: array<string, string>}|null
	 */
	private function readClass(string $source, string $class): ?array {

		$tokens = array_values(array_filter(token_get_all($source), fn($token) => is_array($token) === FALSE or in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE], TRUE) === FALSE));

		$parent = NULL;
		$methods = [];
		$method = NULL;
		$depth = NULL;

		foreach($tokens as $i => $token) {

			[$type, $text] = is_array($token) ? [$token[0], $token[1]] : [NULL, $token];

			if($depth === NULL) {

				if($type === T_CLASS and is_array($tokens[$i + 1] ?? NULL) and $tokens[$i + 1][1] === $class) {

					$depth = 0;

					if(is_array($tokens[$i + 2] ?? NULL) and $tokens[$i + 2][0] === T_EXTENDS) {
						$parent = $tokens[$i + 3][1];
					}

				}

				continue;

			}

			if($text === '{' or $type === T_CURLY_OPEN or $type === T_DOLLAR_OPEN_CURLY_BRACES) {

				// Le nom par `getFunctionName()`, qui le lit sur le texte du jeton : une méthode `match()` ou `list()`
				// ne sort pas sous `T_STRING`. Le découpage reste celui d'ici, borné à la classe nommée du fichier.
				if($depth === 1) {
					$method = static::getFunctionName($tokens, $i);
					$methods[$method] = '';
				}

				$depth++;
			} else if($text === '}') {

				$depth--;

				if($depth === 1) {
					$method = NULL;
				} else if($depth === 0) {
					break;
				}

			}

			if($method !== NULL) {
				$methods[$method] .= $text.' ';
			}

		}

		if($depth === NULL) {
			return NULL;
		}

		return [
			'parent' => $parent,
			'methods' => array_map(fn(string $code) => str_replace(' -> ', '->', str_replace(' :: ', '::', $code)), $methods),
		];

	}

	/**
	 * Les appels de Lib que porte le code d'une méthode de `$package\$class` : `self::` et `static::` rendus à leur
	 * classe, `parent::` laissé tel quel, une Lib du même package ou d'un autre par son nom complet.
	 *
	 * @return string[]
	 */
	private function getLibCalls(string $package, string $class, string $code): array {

		$calls = [];

		preg_match_all('/\b(self|static|parent)::([A-Za-z0-9_]+) \(/', $code, $matches, PREG_SET_ORDER);

		foreach($matches as [, $scope, $method]) {
			$calls[] = ($scope === 'parent') ? 'parent::'.$method : $package.'\\'.$class.'::'.$method;
		}

		preg_match_all('/(?<![A-Za-z0-9_\\\\])([A-Z][A-Za-z0-9]*Lib)::([A-Za-z0-9_]+) \(/', $code, $matches, PREG_SET_ORDER);

		foreach($matches as [, $other, $method]) {
			$calls[] = $package.'\\'.$other.'::'.$method;
		}

		preg_match_all('/(?<![A-Za-z0-9_\\\\])\\\\?([a-z][A-Za-z0-9]*)\\\\([A-Z][A-Za-z0-9]*Lib)::([A-Za-z0-9_]+) \(/', $code, $matches, PREG_SET_ORDER);

		foreach($matches as [, $otherPackage, $other, $method]) {
			$calls[] = $otherPackage.'\\'.$other.'::'.$method;
		}

		$calls = array_values(array_unique($calls));
		sort($calls);

		return $calls;

	}

	/**
	 * Le code d'une méthode de Lib, cherché dans sa classe puis dans ses classes mères qui sont des Lib, et la classe
	 * qui la porte. NULL quand elle vient de la classe générée (`<Module>Crud`) ou d'une classe hors des Lib.
	 *
	 * @return array{0: string, 1: string, 2: string}|null le package, la classe et le code
	 */
	private function findLibMethod(string $package, string $class, string $method): ?array {

		$lib = $this->getLibClass($package, $class);

		if($lib === NULL) {
			return NULL;
		}

		if(array_key_exists($method, $lib['methods'])) {
			return [$package, $class, $lib['methods'][$method]];
		}

		if(preg_match('/^(?:\\\\?([a-z][A-Za-z0-9]*)\\\\)?([A-Z][A-Za-z0-9]*Lib)$/', $lib['parent'] ?? '', $match) === 1) {
			return $this->findLibMethod(($match[1] === '') ? $package : $match[1], $match[2], $method);
		}

		return NULL;

	}

	private static ?array $libPermises = NULL;

	/**
	 * Les exceptions de `LIB_PERMISES` et celles que chaque package présent déclare dans son fichier
	 * `LIB_PERMISES_FICHIER`, avec ce qui fausse un fichier : posé hors du `test/` de son package, illisible, une
	 * entrée sans `appels` ou sans `raison`, une Lib d'un autre package, une méthode déjà déclarée.
	 *
	 * @return array{array<string, array{appels: string[], empreinte?: string, raison: string}>, string[]}
	 */
	private function getLibPermises(): array {

		if(self::$libPermises !== NULL) {
			return self::$libPermises;
		}

		$permises = self::LIB_PERMISES;
		$breaches = [];

		foreach(\dev\SentinelLib::getFiles(self::LIB_PERMISES_FICHIER) as $file => $path) {
			[$permises, $breachesFile] = $this->readLibPermises($file, file_get_contents($path), $permises);
			$breaches = array_merge($breaches, $breachesFile);
		}

		return self::$libPermises = [$permises, $breaches];

	}

	/**
	 * Les exceptions d'un fichier `LIB_PERMISES_FICHIER` ajoutées à `$permises`, et ce qui le fausse.
	 *
	 * @return array{array<string, array{appels: string[], empreinte?: string, raison: string}>, string[]}
	 */
	private function readLibPermises(string $file, string $content, array $permises): array {

		if(basename($file) !== self::LIB_PERMISES_FICHIER or basename(dirname($file)) !== 'test') {
			return [$permises, [$file.' : hors du dossier test/ de son package, la sentinelle ne le lit pas']];
		}

		$package = basename(dirname($file, 2));
		$declared = json_decode($content, TRUE);

		if(is_array($declared) === FALSE) {
			return [$permises, [$file.' : JSON illisible']];
		}

		$breaches = [];

		foreach($declared as $permise => $permis) {

			if(str_starts_with($permise, $package.'\\') === FALSE) {
				$breaches[] = $file.' : '.$permise.' n\'est pas une Lib de '.$package.', que seul son package déclare';
			} else if(array_key_exists($permise, $permises)) {
				$breaches[] = $file.' : '.$permise.' déjà déclarée';
			} else if(is_array($permis) === FALSE or is_array($permis['appels'] ?? NULL) === FALSE or is_string($permis['raison'] ?? NULL) === FALSE) {
				$breaches[] = $file.' : '.$permise.' sans appels ou sans raison';
			} else {
				$permises[$permise] = $permis;
			}

		}

		return [$permises, $breaches];

	}

	/**
	 * Ce qu'une méthode de `LIB_PERMISES` fait de plus que sa déclaration : un appel de son corps qu'elle ne déclare
	 * pas ou un appel déclaré que son corps ne fait plus, et une lecture de sélection complète (`getSelection()`,
	 * `getById()`, `getByIds()`) dans son corps ou dans celui d'une méthode qu'elle atteint de proche en proche.
	 *
	 * @param array<string, array{appels: string[], empreinte?: string, raison: string}> $permises
	 * @return string[]
	 */
	private function getPermittedBreaches(array $permises): array {

		$breaches = [];

		foreach($permises as $permise => $permis) {

			['appels' => $declared, 'empreinte' => $empreinte] = $permis + ['empreinte' => NULL];

			[$package, $rest] = explode('\\', $permise, 2);
			[$class, $method] = explode('::', $rest);

			if($this->getLibClass($package, $class) === NULL and $this->isPublishedCopy()) {
				continue;
			}

			$found = $this->findLibMethod($package, $class, $method);

			if($found === NULL) {
				$breaches[] = $permise.' : méthode introuvable dans son .l.php, l\'exception se retire';
				continue;
			}

			$print = self::getBodyPrint($found[2]);

			if($empreinte !== NULL and $empreinte !== $print) {
				$breaches[] = $permise.' : corps changé depuis sa raison, empreinte '.$print.' et non '.$empreinte;
			}

			$calls = $this->getLibCalls($package, $class, $found[2]);

			foreach(array_diff($calls, $declared) as $call) {
				$breaches[] = $permise.' appelle '.$call.', que sa déclaration ne nomme pas';
			}

			foreach(array_diff($declared, $calls) as $call) {
				$breaches[] = $permise.' n\'appelle plus '.$call.', que sa déclaration nomme';
			}

			$queue = [[$package, $class, $method]];
			$seen = [];

			while($queue !== []) {

				[$queuePackage, $queueClass, $queueMethod] = array_shift($queue);
				$key = $queuePackage.'\\'.$queueClass.'::'.$queueMethod;

				if(array_key_exists($key, $seen)) {
					continue;
				}

				$seen[$key] = TRUE;
				$reached = $this->findLibMethod($queuePackage, $queueClass, $queueMethod);

				if($reached === NULL) {
					continue;
				}

				if(preg_match('/\b(getSelection|getById|getByIds) \(/', $reached[2], $match) === 1) {
					$breaches[] = $permise.' lit la sélection complète d\'un module : '.$match[1].'() dans '.$key;
				}

				foreach($this->getLibCalls($reached[0], $reached[1], $reached[2]) as $call) {

					if(str_starts_with($call, 'parent::')) {
						continue;
					}

					[$callPackage, $callRest] = explode('\\', $call, 2);

					// Le journal d'une erreur (`\dev\ErrorPhpLib`) lit l'utilisateur connecté pour le nommer, sous un `try` :
					// sa lecture ne peut pas arrêter `data/upgrade`, et la suivre refuserait toute Lib qui attrape une exception.
					if($callPackage === 'dev') {
						continue;
					}

					$queue[] = [$callPackage, ...explode('::', $callRest)];

				}

			}

		}

		return $breaches;

	}

	/**
	 * L'empreinte du corps d'une méthode, lu sans commentaire ni espace : une retouche de forme la garde, un
	 * changement de code la change.
	 */
	private static function getBodyPrint(string $code): string {
		return substr(sha1($code), 0, 12);
	}

	/**
	 * Les index que le script retire, `DROP INDEX` ou `DROP KEY` dans ses chaines, `dropIndex(` ou `dropIndexes(`
	 * du gestionnaire du cadriciel dans son code, quand il ne lit pas les index de la table par
	 * `SchemaLib::getIndexes()`. Le nom retiré n'est pas suivi : en dur, par une constante ou par la variable
	 * d'une boucle sur une constante, il vient de la base de l'auteur, et seule la lecture par les colonnes le
	 * retrouve ailleurs. Plus large que le retrait seul, comme `getSchemaForms()` : un `DROP INDEX` cité dans le
	 * texte d'`IRREVERSIBLE` ou d'un message, et le retrait d'un index temporaire que le script pose lui-même
	 * sous son nom, sont refusés aussi ; le script lit alors par `getIndexes()`.
	 *
	 * @return string[]
	 */
	private function getIndexDropsByName(string $script): array {

		$code = $this->getCode($script);

		if(preg_match('/\bSchemaLib\s*::\s*getIndexes\s*\(/', $code) === 1) {
			return [];
		}

		preg_match_all('/\bDROP\s+(INDEX|KEY)\b/i', implode(' ', $this->getStatements($script)), $matches);
		preg_match_all('/->\s*(dropIndex(?:es)?)\s*\(/', $code, $calls);

		return array_values(array_unique(array_merge(
			array_map(fn(string $form) => 'DROP '.strtoupper($form), $matches[1]),
			array_map(fn(string $call) => $call.'(', $calls[1])
		)));

	}

	/**
	 * @return string[]
	 */
	private function getBreaches(string $name, string $script, ?string $markdown): array {

		$breaches = [];

		if($markdown === NULL) {
			$breaches[] = 'sans son .md';
		}

		if(preg_match('/^<\?php\s+return new class extends \\\\data\\\\Upgrade(Floor)?Lib \{/', $script) !== 1) {
			$breaches[] = 'ne rend pas une classe de \data\UpgradeLib';
		}

		$floor = (preg_match('/^<\?php\s+return new class extends \\\\data\\\\UpgradeFloorLib \{/', $script) === 1);

		$methods = $this->getMethods($script);
		$byColumns = (strcmp(substr($name, 0, 10), self::PAR_COLONNES_DEPUIS) >= 0);
		$runByColumns = (strcmp(substr($name, 0, 10), self::RUN_PAR_COLONNES_DEPUIS) >= 0);

		if($methods === NULL) {
			$breaches[] = 'du code hors de la classe';
		} else {

			if(array_key_exists('__construct', $methods)) {
				$breaches[] = 'un constructeur, joué dès le require';
			}

			if($floor) {

				if(array_key_exists('check', $methods) === FALSE or array_key_exists('run', $methods)) {
					$breaches[] = 'un témoin du plancher porte check() et pas run(), que sa classe interdit';
				}

			} else if(array_key_exists('check', $methods) === FALSE or array_key_exists('run', $methods) === FALSE) {
				$breaches[] = 'sans check() ou sans run(), une erreur que le try de la lecture n\'attrape pas';
			}

			foreach($this->getCheckWrites($methods) as $found) {
				$breaches[] = 'check() ne se contente pas de lire : '.$found;
			}

			if($byColumns and preg_match('/::getSelection \(/', $this->getCalledCode($methods, 'check')) === 1) {
				$breaches[] = 'check() lit la sélection complète d\'un module : getSelection()';
			}

			if($runByColumns and preg_match('/::getSelection \(/', $this->getCalledCode($methods, 'run')) === 1) {
				$breaches[] = 'run() lit la sélection complète d\'un module : getSelection()';
			}

			if($byColumns) {

				foreach($this->getModuleLibCalls($methods, 'check') as $found) {
					$breaches[] = 'check() appelle une Lib de module : '.$found;
				}

			}

			if($runByColumns) {

				foreach($this->getModuleLibCalls($methods, 'run') as $found) {
					$breaches[] = 'run() appelle une Lib de module : '.$found;
				}

			}

		}

		if($byColumns) {

			foreach($this->getIndexDropsByName($script) as $found) {
				$breaches[] = 'retire un index sans le lire par SchemaLib::getIndexes() : '.$found;
			}

		}

		try {

			$declaration = UpgradeDeclarationLib::read($script);

			if($declaration['IRREVERSIBLE'] === NULL) {

				foreach($this->getDestructive($script) as $found) {
					$breaches[] = 'détruit sans déclarer IRREVERSIBLE : '.$found;
				}

			}

			if(UpgradeLib::readServers($declaration['SERVERS']) !== NULL) {

				foreach($this->getSchemaForms($script) as $found) {
					$breaches[] = 'borné par SERVERS et porte du schéma, qui se joue partout : '.$found;
				}

			}

		} catch(\Exception $e) {
			$breaches[] = 'constante illisible : '.$e->getMessage();
		}

		foreach($this->getNotNullWithoutDefault($script) as $found) {
			$breaches[] = 'ADD COLUMN NOT NULL sans DEFAULT : '.$found;
		}

		if(preg_match_all('/\b([a-z][A-Za-z]*\/configure\/[A-Za-z0-9]+)\b/', $script, $matches) > 0) {
			$breaches[] = 'appelle une route de page/configure/ : '.implode(', ', array_unique($matches[1]));
		}

		if(preg_match_all('/\b((?:dev_|demo_)?ouvretaferme)\b/', $script, $matches) > 0) {
			$breaches[] = 'écrit un nom de base : '.implode(', ', array_unique($matches[1]));
		}

		// À étapes, le `.md` joue son script par une étape `script`, que `MigrationPlayLib::getScriptElsewhere()`
		// rattache au script de même nom et qui ne porte aucune autre clé : ni bloc à comparer, ni constante redite, une ligne `- Pas avant :` y
		// étant la fenêtre d'une autre étape. Ses autres refus sont ceux de `MigrationFormatSentinel`.
		if($markdown !== NULL and MigrationFormatLib::isStepped($markdown)) {

			if(array_filter(MigrationFormatLib::read($markdown)['steps'], fn(array $step) => $step['nature'] === 'script') === []) {
				$breaches[] = '.md à étapes sans étape script';
			}

		} else if($markdown !== NULL) {

			foreach([
				'## Vérifier' => '-e dev data/upgrade dry=1 only='.$name,
				'## Jouer' => '-e dev data/upgrade only='.$name,
				'## En production' => '-e prod data/upgrade only='.$name
			] as $title => $command) {

				if(preg_match('/'.preg_quote($command, '/').'(?![A-Za-z0-9_-])/', $this->getSection($markdown, $title)) !== 1) {
					$breaches[] = $title.' ne joue pas data/upgrade '.substr($command, strpos($command, 'data/upgrade ') + 13);
				}

			}

			if(strcmp(substr($name, 0, 10), self::CONSTANTES_DEPUIS) >= 0) {

				if(preg_match('/^## ⚠️ Irréversible/mu', $markdown) === 1) {
					$breaches[] = '.md qui redit IRREVERSIBLE, à porter par la constante';
				}

				if(preg_match('/^(?:- )?Pas avant :/mu', $markdown) === 1) {
					$breaches[] = '.md qui redit NOT_BEFORE, à porter par la constante';
				}

			}

		}

		return $breaches;

	}

	private function getSection(string $markdown, string $title): string {

		$start = strpos($markdown, "\n".$title."\n");

		if($start === FALSE and str_starts_with($markdown, $title."\n")) {
			$start = 0;
		}

		if($start === FALSE) {
			return '';
		}

		$end = strpos($markdown, "\n## ", $start + strlen($title) + 1);

		return substr($markdown, $start, $end === FALSE ? NULL : $end - $start);

	}

	/**
	 * Les scripts de `migration/` et du `migration/` de chaque package, par chemin suivi.
	 *
	 * @return array<string, string>
	 */
	private function getScriptFiles(): array {

		$files = [];

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if($this->isMigrationScript($file)) {
				$files[$file] = $path;
			}

		}

		return $files;

	}

	/**
	 * Une copie publiée ne porte ni les `migration/*.md` ni les modules fermés (`MainSetting::EXPORT_PRIVATE_PATHS`) :
	 * un script n'y a pas de `.md` à rejoindre, ni de table privée à ne pas nommer. Elle se reconnaît à un package
	 * fermé qu'elle n'emporte pas, la formation (`ClosedBoundarySentinelTest::CLOSED_PACKAGES`).
	 */
	private function isPublishedCopy(): bool {

		return \Package::exists('training') === FALSE;

	}

	private function isMigrationScript(string $file): bool {

		// Le package `migration` porte le nom du dossier des scripts : ses Lib, modules et tests n'en sont pas.
		if(preg_match('#^internal/migration/(lib|module|test)/#', $file) === 1) {
			return FALSE;
		}

		return str_contains('/'.dirname($file).'/', '/migration/');

	}

	/**
	 * @return array<string, string>
	 */
	private function getMigrationFiles(string $extension): array {

		$files = [];

		foreach(\dev\SentinelLib::getFiles($extension) as $file => $path) {

			if(dirname($file) === 'migration') {
				$files[$file] = $path;
			}

		}

		return $files;

	}

}
