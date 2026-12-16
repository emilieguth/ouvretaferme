<?php
namespace portability;

require_once __DIR__.'/ObserverFollowFixture.php';

/**
 * La lecture d'une structure pour son propriétaire (`ExportLib::exportPortability()`) : ce qu'elle refuse, et ce
 * qu'elle remet. Elle partage l'instantané et la classification de la copie, et s'en écarte par son
 * destinataire : la ligne de la structure et les comptes de ses membres partent réduits à une liste positive,
 * tout autre compte cité part sans son nom (`ExportLib::ACCOUNT_OUT_NAME`), et ce qui reste fermé à la
 * publication ne part pas.
 *
 * Tout se joue sur le décor des tests (`\structure\FixtureLib`). L'export refuse de lire dans une transaction :
 * les cas qui ont besoin d'une ligne que le décor n'a pas la posent dans la base de F1 et la retirent ensuite.
 *
 * Lancement : dev/test package=portability file=ExportPortability
 */
class ExportPortabilityTest extends \Test {

	public function init(): void {

		// L'export refuse une base en retard sur le code et ne la migre pas : celles que ces cas lisent le sont ici.
		foreach([\structure\FixtureLib::F1, \structure\FixtureLib::F11] as $structure) {

			$eStructure = \structure\StructureLib::getById($structure);

			if($eStructure->notEmpty()) {
				\structure\StructureLib::keepConnection(fn() => \structure\FixtureLib::connect($eStructure, migrate: TRUE));
			}

		}

	}

	public function testAcceptPortability(): void {

		$this->assertTrue(ExportLib::acceptPortability($this->getStructure()), 'un producteur réel ouvert part');
		$this->assertTrue(ExportLib::acceptPortability($this->getStructure(producerType: \structure\Structure::TEST)), 'une ferme de test part');
		$this->assertTrue(ExportLib::acceptPortability($this->getStructure(producerType: NULL)), 'un producteur sans type de producteur part');
		$this->assertFalse(ExportLib::acceptPortability($this->getStructure(producerType: \structure\Structure::TRAINING)), 'une structure de formation ne part pas');
		$this->assertFalse(ExportLib::acceptPortability($this->getStructure(producerType: \structure\Structure::SCHOOL)), 'une ferme école ne part pas');
		$this->assertFalse(ExportLib::acceptPortability($this->getStructure(producerType: \structure\Structure::PROJECT)), 'la ferme projet d\'un groupe ne part pas');
		$this->assertFalse(ExportLib::acceptPortability($this->getStructure(type: \structure\Structure::COMMUNITY)), 'un groupe ne part pas');
		$this->assertFalse(ExportLib::acceptPortability($this->getStructure(type: \structure\Structure::AMAP)), 'une AMAP ne part pas');
		$this->assertFalse(ExportLib::acceptPortability($this->getStructure(status: \structure\Structure::CLOSED)), 'une structure fermée ne part pas');

	}

	/**
	 * Seul un administrateur actif de la structure la reçoit, relu dans l'instantané : ni un autre membre, ni
	 * l'administrateur d'une autre structure.
	 */
	public function testRefusesWhoDoesNotOwn(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		$eUserPlanning = \user\UserLib::getByEmail('decor.f1.planning@example.org');
		$eUserOther = \user\UserLib::getByEmail('decor.f2.admin@example.org');

		if($this->assertDecorPresent($eStructure->notEmpty() and $eUserPlanning->notEmpty() and $eUserOther->notEmpty(), 'la structure F1 du décor, sa planificatrice et l\'administratrice de F2') === FALSE) {
			return;
		}

		$this->assertRefused($eStructure, $eUserPlanning, 'User #'.$eUserPlanning['id'].' does not own structure #'.$eStructure['id'], 'un membre qui n\'administre pas la structure');
		$this->assertRefused($eStructure, $eUserOther, 'User #'.$eUserOther['id'].' does not own structure #'.$eStructure['id'], 'l\'administratrice d\'une autre structure');

	}

	public function testRefusesCommunity(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::G3);
		$eUser = \user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructure['type'] === \structure\Structure::COMMUNITY and $eUser->notEmpty(), 'le groupe G3 du décor') === FALSE) {
			return;
		}

		$this->assertRefused($eStructure, $eUser, 'Structure #'.$eStructure['id'].' cannot be exported to its owner', 'un groupe');

	}

	/**
	 * La structure F1 lue par son administratrice : la tête arrive avant la première part, chaque ligne suit
	 * ses colonnes, rien ne part d'une autre structure ni d'un compte qui n'est pas d'un membre.
	 */
	public function testExportsOwnStructure(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		$eUserOwner = \user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eUserOwner->notEmpty(), 'la structure F1 du décor et son administratrice') === FALSE) {
			return;
		}

		$begun = NULL;
		$partsBefore = 0;
		$parts = [];

		$head = ExportLib::exportPortability($eStructure, $eUserOwner, function(array $head) use(&$begun, &$parts, &$partsBefore) {
			$begun = $head;
			$partsBefore = count($parts);
		}, function(string $part) use(&$parts) {
			$parts[] = json_decode($part, TRUE, 512, JSON_THROW_ON_ERROR);
		});

		$this->assertTrue($begun !== NULL, 'la tête est remise avant la lecture');
		$this->assertEquals(0, $partsBefore, 'aucune part n\'arrive avant la tête');
		$this->assertEquals($head['modules'], $begun['modules'], 'la tête remise avant la première part est celle de la fin');
		$this->assertFalse(array_key_exists('commit', $head), 'la tête ne dit pas le code qui a lu');
		$this->assertEquals((int)$eStructure['id'], $head['structure'], 'la tête dit la structure lue');
		$this->assertTrue($parts !== [], 'la structure part avec ses lignes');

		$modules = $head['modules'];

		// Les modules que la copie écarte, et qui partent réduits.
		$this->assertEquals(
			['id', 'name', 'type', 'producerType', 'legalName', 'legalEmail', 'phone', 'siret', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'legalCountry', 'legalCategory', 'version', 'interstitials', 'createdAt', 'status'],
			$this->getProperties($modules, 'structure\Structure'),
			'la structure part sous sa liste positive, dans l\'ordre du modèle'
		);
		$this->assertEquals(['id', 'firstName', 'lastName', 'loggedAt', 'createdAt', 'ping'], $this->getProperties($modules, 'user\User'), 'un compte part sous son seul nom');

		$headCopy = ExportLib::getHeadModules();

		$this->assertEquals(ExportLib::ROLE_EMPTY, $this->getRole($modules, 'selling\Customer', 'user'), 'la fiche d\'un client part sans son compte en ligne');
		$this->assertEquals(ExportLib::ROLE_ACCOUNT, $this->getRole($headCopy, 'selling\Customer', 'user'), 'la copie garde le compte d\'un client, que l\'import remplace');
		$this->assertFalse(isset($headCopy['user\User']) or isset($headCopy['structure\Structure']), 'la copie n\'emporte ni la structure ni les comptes');

		foreach(array_keys($modules) as $module) {

			$directory = substr(\Package::getPath(ExportLib::getModules()[$module]->getPackage()), strlen(LIME_DIRECTORY) + 1).'/';

			$this->assertFalse(\main\MainSetting::isExportPrivate($directory), 'le module '.$module.' n\'est pas fermé à la publication');

		}

		$members = [];

		foreach(\structure\Member::model()->select('user')->whereStructure($eStructure)->getColumn('user') as $eUser) {
			$members[(int)$eUser['id']] = TRUE;
		}

		$users = [];
		$emails = array_keys(\structure\FixtureLib::USERS);
		$found = [];

		foreach($parts as [$module, $lines]) {

			$columns = $modules[$module]['columns'];

			foreach($lines as $line) {

				$this->assertEquals(count($columns), count($line), 'une ligne de '.$module.' suit les colonnes de sa tête');

				foreach($columns as $position => [$property, $type, $role]) {

					$value = $line[$position];

					if($role === ExportLib::ROLE_STRUCTURE and $value !== NULL) {
						$this->assertEquals((string)$eStructure['id'], $value, 'une ligne de '.$module.' appartient à la structure lue');
					}

					if($role === ExportLib::ROLE_ACCOUNT and $value !== NULL and $type !== 'json') {
						$this->assertTrue(in_array((int)$value, $head['accounts'], TRUE), 'le compte cité par '.$module.'::'.$property.' se relève dans la tête');
					}

					if(is_string($value)) {

						foreach($emails as $email) {

							if(str_contains($value, $email)) {
								$found[$module.'::'.$property] = TRUE;
							}

						}

					}

				}

				if($module === 'user\User') {
					$users[] = (int)$line[0];
				}

			}

		}

		sort($users);
		$expected = array_values(array_unique(array_merge(array_keys($members), $head['accounts'])));
		sort($expected);

		$this->assertEquals($expected, $users, 'chaque membre et chaque compte cité part, une fois, et aucun autre compte');
		$this->assertEquals([], array_keys($found), 'aucune adresse de connexion d\'un compte ne part');

	}

	/**
	 * Une structure dont la base n'a jamais reçu la comptabilité part sans elle, au lieu d'être refusée sur une
	 * table absente : F11 du décor, un producteur ouvert sans comptabilité.
	 */
	public function testExportsWithoutAccounting(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F11);
		$eUserOwner = \user\UserLib::getByEmail('decor.c.admin@example.org');

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructure['status'] === \structure\Structure::ACTIVE and $eUserOwner->notEmpty(), 'la structure F11 du décor, ouverte, et son administratrice') === FALSE) {
			return;
		}

		$head = ExportLib::exportPortability($eStructure, $eUserOwner, function() {}, function() {});

		$accounting = array_filter(array_keys($head['modules']), fn(string $module) => in_array(explode('\\', $module)[0], \structure\StructureSetting::getAccountingPackages(), TRUE));

		$this->assertTrue(isset($head['modules']['series\Series']), 'la production part');
		$this->assertEquals([], array_values($accounting), 'aucun module de la comptabilité ne part');

	}

	/**
	 * Deux lignes posées dans la base de F1 le temps du cas, puis retirées : le temps de travail d'un compte sans
	 * adhésion, le jour où l'administratrice a le sien, et un commentaire qui renvoie vers une intervention qui
	 * n'existe pas. Le compte part sous sa valeur, en ligne `user\User` sans nom, et ne heurte pas la clé unique
	 * `(structure, user, date)` ; le commentaire est écarté et compté, l'archive part quand même.
	 */
	public function testAccountsOutAndOrphans(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		$eUserOwner = \user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR);
		$eUserOut = \user\UserLib::getByEmail('decor.f2.admin@example.org');
		$eUserSkipped = \user\UserLib::getByEmail('decor.sans.structure@example.org');
		$eUserPlanned = \user\UserLib::getByEmail('decor.f4.admin@example.org');

		if($this->assertDecorPresent($eStructure->notEmpty() and $eUserOwner->notEmpty() and $eUserOut->notEmpty() and $eUserSkipped->notEmpty() and $eUserPlanned->notEmpty(), 'la structure F1 du décor, son administratrice, les administratrices de F2 et de F4 et le compte sans structure') === FALSE) {
			return;
		}

		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		$mWorkingTime = \hr\WorkingTime::model();
		$mComment = \series\Comment::model();
		$pdo = $mWorkingTime->pdo();
		$tableWorkingTime = $pdo->api->field($mWorkingTime->getDatabase()).'.'.$pdo->api->field($mWorkingTime->getTable());
		$tableComment = $pdo->api->field($mComment->getDatabase()).'.'.$pdo->api->field($mComment->getTable());
		$tableTask = $pdo->api->field(\series\Task::model()->getDatabase()).'.'.$pdo->api->field(\series\Task::model()->getTable());

		$structure = (int)$eStructure['id'];
		$userOut = (int)$eUserOut['id'];
		$userSkipped = (int)$eUserSkipped['id'];
		$userPlanned = (int)$eUserPlanned['id'];
		$action = (int)$pdo->selectUnique('SELECT MIN(`id`) FROM '.$pdo->api->field(\work\Action::model()->getDatabase()).'.'.$pdo->api->field(\work\Action::model()->getTable()));
		$category = (int)$pdo->selectUnique('SELECT MIN(`id`) FROM '.$pdo->api->field(\work\Category::model()->getDatabase()).'.'.$pdo->api->field(\work\Category::model()->getTable()));
		$taskAbsent = (int)$pdo->selectUnique('SELECT COALESCE(MAX(`id`), 0) FROM '.$tableTask) + 1000;

		$ids = [];

		try {

			foreach([(int)$eUserOwner['id'], $userOut] as $user) {
				$pdo->exec('INSERT INTO '.$tableWorkingTime.' (`structure`, `user`, `date`, `time`, `createdAt`) VALUES ('.$structure.', '.$user.', \'1999-01-04\', 1, NOW())');
				$ids['workingTime'][] = (int)$pdo->lastInsertId();
			}

			// Écrites à la main : `build()` refuserait l'intervention absente que le commentaire vise exprès.
			$pdo->exec('INSERT INTO '.$tableComment.' (`structure`, `createdBy`, `task`, `text`, `createdAt`) VALUES ('.$structure.', '.$userSkipped.', '.$taskAbsent.', \'orphelin\', NOW())');
			$ids['comment'][] = (int)$pdo->lastInsertId();

			$pdo->exec('INSERT INTO '.$tableTask.' (`structure`, `action`, `category`, `status`, `methods`, `plannedUsers`, `products`, `tools`, `createdBy`, `createdAt`) VALUES ('.$structure.', '.(int)$action.', '.(int)$category.', \'todo\', \'[]\', \'['.$userPlanned.']\', \'[]\', \'[]\', '.(int)$eUserOwner['id'].', NOW())');
			$ids['task'][] = (int)$pdo->lastInsertId();

			$parts = [];

			$head = ExportLib::exportPortability($eStructure, $eUserOwner, function() {}, function(string $part) use(&$parts) {
				$parts[] = json_decode($part, TRUE, 512, JSON_THROW_ON_ERROR);
			});

		} finally {
			$pdo->exec('DELETE FROM '.$tableWorkingTime.' WHERE `id` IN ('.implode(', ', $ids['workingTime'] ?? [0]).')');
			$pdo->exec('DELETE FROM '.$tableComment.' WHERE `id` IN ('.implode(', ', $ids['comment'] ?? [0]).')');
			$pdo->exec('DELETE FROM '.$tableTask.' WHERE `id` IN ('.implode(', ', $ids['task'] ?? [0]).')');
		}

		$columnsUser = array_column($head['modules']['user\User']['columns'], 0);
		$columnsTime = array_column($head['modules']['hr\WorkingTime']['columns'], 0);
		$columnsTask = array_column($head['modules']['series\Task']['columns'], 0);
		$users = [];
		$times = [];
		$comments = [];
		$tasks = [];

		foreach($parts as [$module, $lines]) {

			foreach($lines as $line) {

				if($module === 'user\User') {
					$users[(int)$line[array_search('id', $columnsUser)]] = array_combine($columnsUser, $line);
				} else if($module === 'hr\WorkingTime') {
					$times[] = array_combine($columnsTime, $line);
				} else if($module === 'series\Comment') {
					$comments[] = $line;
				} else if($module === 'series\Task') {
					$task = array_combine($columnsTask, $line);
					$tasks[(int)$task['id']] = $task;
				}

			}

		}

		$timesOut = array_values(array_filter($times, fn(array $time) => $time['date'] === '1999-01-04'));

		$this->assertEquals([(string)$eUserOwner['id'], (string)$userOut], array_column($timesOut, 'user'), 'le temps de travail part sous le compte qui l\'a saisi, sans heurter celui de l\'administratrice');
		$this->assertTrue(in_array($userOut, $head['accounts'], TRUE), 'le compte sans adhésion se relève dans la tête');
		$this->assertTrue(isset($users[$userOut]) and array_key_exists('firstName', $users[$userOut]) and $users[$userOut]['firstName'] === NULL, 'le compte sans adhésion part sans prénom');
		$this->assertEquals(ExportLib::ACCOUNT_OUT_NAME, $users[$userOut]['lastName'] ?? NULL, 'le compte sans adhésion part sans son nom');
		$this->assertEquals($eUserOwner['lastName'], $users[(int)$eUserOwner['id']]['lastName'] ?? NULL, 'un membre part sous son nom');
		$this->assertEquals([], array_values(array_diff($head['accounts'], array_keys($users))), 'chaque compte cité a sa ligne');
		$this->assertEquals('['.$userPlanned.']', $tasks[$ids['task'][0]]['plannedUsers'] ?? NULL, 'un json de comptes part tel qu\'il est lu, compte sans adhésion compris');
		$this->assertEquals(ExportLib::ACCOUNT_OUT_NAME, $users[$userPlanned]['lastName'] ?? NULL, 'le compte que seul un json cite part en ligne réduite');
		$this->assertEquals(1, $head['skipped']['series\Comment'] ?? 0, 'le commentaire orphelin est écarté et compté');
		$this->assertFalse(in_array($userSkipped, $head['accounts'], TRUE) or isset($users[$userSkipped]), 'un compte que seule une ligne écartée cite ne part pas');
		$this->assertEquals([], array_values(array_filter($comments, fn(array $line) => in_array('orphelin', $line, TRUE))), 'le commentaire orphelin ne part pas');

	}

	/**
	 * Une ligne orpheline d'un module que d'autres lignes visent, une intervention dont l'action n'existe pas, ne
	 * s'écarte pas : un commentaire ou un temps de travail renverrait vers elle. L'archive est refusée.
	 */
	public function testOrphanTargetedStops(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		$eUserOwner = \user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eUserOwner->notEmpty(), 'la structure F1 du décor et son administratrice') === FALSE) {
			return;
		}

		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		$mTask = \series\Task::model();
		$pdo = $mTask->pdo();
		$tableTask = $pdo->api->field($mTask->getDatabase()).'.'.$pdo->api->field($mTask->getTable());
		$tableAction = $pdo->api->field(\work\Action::model()->getDatabase()).'.'.$pdo->api->field(\work\Action::model()->getTable());

		$actionAbsent = (int)$pdo->selectUnique('SELECT COALESCE(MAX(`id`), 0) FROM '.$tableAction) + 1000;
		$category = (int)$pdo->selectUnique('SELECT MIN(`id`) FROM '.$pdo->api->field(\work\Category::model()->getDatabase()).'.'.$pdo->api->field(\work\Category::model()->getTable()));

		$id = NULL;
		$message = NULL;

		try {

			// Une intervention écrite à la main : `build()` refuserait l'action absente, que le cas pose exprès.
			$pdo->exec('INSERT INTO '.$tableTask.' (`structure`, `action`, `category`, `status`, `methods`, `plannedUsers`, `products`, `tools`, `createdBy`, `createdAt`) VALUES ('.(int)$eStructure['id'].', '.$actionAbsent.', '.$category.', \'todo\', \'[]\', \'[]\', \'[]\', \'[]\', '.(int)$eUserOwner['id'].', NOW())');
			$id = (int)$pdo->lastInsertId();

			ExportLib::exportPortability($eStructure, $eUserOwner, function() {}, function() {});

		} catch(\Exception $e) {
			$message = $e->getMessage();
		} finally {

			if($id !== NULL) {
				$pdo->exec('DELETE FROM '.$tableTask.' WHERE `id` = '.$id);
			}

		}

		$this->assertEquals('Property series\\Task::action refers to line #'.$actionAbsent.', which is not exported, and cannot leave empty', $message, 'l\'intervention orpheline refuse l\'archive');

	}

	/**
	 * Une cagnotte qui ne suit pas son client (`ExportLib::getFollows()`) : celle d'un client absent et celle d'un
	 * client d'une autre structure s'écartent et se comptent, et le règlement qui les vise part avec un renvoi vide.
	 * La cagnotte d'une autre structure ouverte sur un client de F1 ne part pas et ne se compte pas.
	 */
	public function testWalletFollowsCustomer(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);
		$eUserOwner = \user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructureOther->notEmpty() and $eUserOwner->notEmpty(), 'les structures F1 et F2 du décor et l\'administratrice de F1') === FALSE) {
			return;
		}

		$mWallet = \payment\Wallet::model();
		$pdo = $mWallet->pdo();
		$tableWallet = $pdo->api->field($mWallet->getDatabase()).'.'.$pdo->api->field($mWallet->getTable());
		$tablePayment = $pdo->api->field(\payment\Payment::model()->getDatabase()).'.'.$pdo->api->field(\payment\Payment::model()->getTable());
		$tableCustomer = $pdo->api->field(\selling\Customer::model()->getDatabase()).'.'.$pdo->api->field(\selling\Customer::model()->getTable());
		$tableMethod = $pdo->api->field(\payment\Method::model()->getDatabase()).'.'.$pdo->api->field(\payment\Method::model()->getTable());

		$structure = (int)$eStructure['id'];
		$structureOther = (int)$eStructureOther['id'];
		$country = (int)\user\CountryLib::getByCode('FR')['id'];

		// Un client de F1, un client de F2 et un moyen de paiement de F1, posés à la main et retirés avec les
		// cagnottes : l'archive se lit hors de toute transaction du test, et le décor n'en porte aucun.
		$customers = [];

		foreach([$structure, $structureOther] as $structureCustomer) {
			$pdo->exec('INSERT INTO '.$tableCustomer.' (`structure`, `type`, `lastName`, `groups`, `invoiceCountry`, `deliveryCountry`, `createdAt`) VALUES ('.$structureCustomer.', \''.\selling\Customer::PRIVATE.'\', \'zzTest\', \'[]\', '.$country.', '.$country.', NOW())');
			$customers[$structureCustomer] = (int)$pdo->lastInsertId();
		}

		$pdo->exec('INSERT INTO '.$tableMethod.' (`structure`, `name`, `limitCustomers`, `excludeCustomers`, `limitGroups`, `excludeGroups`) VALUES ('.$structure.', \'zzTest\', \'[]\', \'[]\', \'[]\', \'[]\')');
		$method = (int)$pdo->lastInsertId();

		$customer = $customers[$structure];
		$customerOther = $customers[$structureOther];
		$customerAbsent = (int)$pdo->selectUnique('SELECT MAX(`id`) FROM '.$tableCustomer) + 1000;

		$wallets = [];
		$payments = [];
		$parts = [];
		$message = NULL;

		try {

			// Écrites à la main : `build()` refuserait un client absent ou d'une autre structure, que le cas pose exprès.
			foreach([
				'kept' => [$structure, $customer],
				'absent' => [$structure, $customerAbsent],
				'customerOther' => [$structure, $customerOther],
				'structureOther' => [$structureOther, $customer],
			] as $name => [$structureWallet, $customerWallet]) {
				$pdo->exec('INSERT INTO '.$tableWallet.' (`customer`, `structure`, `balance`, `amount`, `source`, `createdAt`) VALUES ('.$customerWallet.', '.$structureWallet.', 0, 0, \''.\payment\Wallet::INITIAL.'\', NOW())');
				$wallets[$name] = (int)$pdo->lastInsertId();
			}

			foreach([
				'kept' => [$wallets['kept'], $wallets['kept']],
				'orphan' => [$wallets['absent'], $wallets['customerOther']],
			] as $name => [$wallet, $methodWallet]) {
				$pdo->exec('INSERT INTO '.$tablePayment.' (`source`, `wallet`, `methodWallet`, `structure`, `method`, `methodName`, `status`, `createdAt`) VALUES (\''.\payment\Payment::WALLET.'\', '.$wallet.', '.$methodWallet.', '.$structure.', '.$method.', \'zzTest\', \''.\payment\Payment::PAID.'\', NOW())');
				$payments[$name] = (int)$pdo->lastInsertId();
			}

			$head = ExportLib::exportPortability($eStructure, $eUserOwner, function() {}, function(string $part) use(&$parts) {
				$parts[] = json_decode($part, TRUE, 512, JSON_THROW_ON_ERROR);
			});

		} catch(\Exception $e) {
			$message = $e->getMessage();
		} finally {

			if($payments !== []) {
				$pdo->exec('DELETE FROM '.$tablePayment.' WHERE `id` IN ('.implode(', ', $payments).')');
			}

			if($wallets !== []) {
				$pdo->exec('DELETE FROM '.$tableWallet.' WHERE `id` IN ('.implode(', ', $wallets).')');
			}

			$pdo->exec('DELETE FROM '.$tableMethod.' WHERE `id` = '.$method);
			$pdo->exec('DELETE FROM '.$tableCustomer.' WHERE `id` IN ('.implode(', ', $customers).')');

		}

		$this->assertEquals(NULL, $message, 'une cagnotte sans son client ne refuse pas l\'archive');

		if($message !== NULL) {
			return;
		}

		$exported = ['payment\Wallet' => [], 'payment\Payment' => []];

		foreach($parts as [$module, $lines]) {

			if(isset($exported[$module])) {

				$columns = array_column($head['modules'][$module]['columns'], 0);

				foreach($lines as $line) {
					$values = array_combine($columns, $line);
					$exported[$module][(int)$values['id']] = $values;
				}

			}

		}

		$walletsExported = $exported['payment\Wallet'];
		$paymentsExported = $exported['payment\Payment'];

		$this->assertTrue(isset($walletsExported[$wallets['kept']]), 'la cagnotte d\'un client de la structure part');
		$this->assertFalse(isset($walletsExported[$wallets['absent']]), 'la cagnotte d\'un client absent ne part pas');
		$this->assertFalse(isset($walletsExported[$wallets['customerOther']]), 'la cagnotte d\'un client d\'une autre structure ne part pas');
		$this->assertFalse(isset($walletsExported[$wallets['structureOther']]), 'la cagnotte d\'une autre structure ne part pas, même ouverte sur un client de celle-ci');
		$this->assertEquals([(string)$structure], array_values(array_unique(array_column($walletsExported, 'structure'))), 'chaque cagnotte qui part est de la structure lue');
		$this->assertEquals(2, $head['skipped']['payment\Wallet'] ?? 0, 'les deux cagnottes de la structure sans leur client se comptent, celle d\'une autre structure non');

		foreach(['wallet', 'methodWallet'] as $property) {
			$this->assertEquals((string)$wallets['kept'], $paymentsExported[$payments['kept']][$property] ?? NULL, 'un règlement garde son renvoi '.$property.' vers une cagnotte qui part');
			$this->assertTrue(isset($paymentsExported[$payments['orphan']]) and $paymentsExported[$payments['orphan']][$property] === NULL, 'un règlement part avec un renvoi '.$property.' vide vers une cagnotte écartée');
		}

	}

	/**
	 * Un suivi ne se déclare que sur un module que sa structure borne : un module enfant n'a pas de colonne
	 * `structure`, et la structure et les comptes se bornent par une condition propre que le suivi effacerait.
	 */
	public function testFollowWithoutStructureStops(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		$eUserOwner = \user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eUserOwner->notEmpty(), 'la structure F1 du décor et son administratrice') === FALSE) {
			return;
		}

		$observers = \Package::getObservers();
		$observersFollow = $observers;
		$observersFollow['lib']['portability']['getExportModulesFollow'][] = 'portabilityFollowFixture';

		foreach([
			'shop\\Department' => ['shop', 'un module enfant'],
			'structure\\Member' => ['user', 'un module commun'],
			'user\\User' => ['id', 'un module à condition propre'],
		] as $module => [$property, $case]) {

			\portabilityFollowFixture\PortabilityObserverLib::$follows = [$module => [$property, 'cas']];
			\Package::setObservers($observersFollow);

			$message = NULL;

			try {
				ExportLib::exportPortability($eStructure, $eUserOwner, function() {}, function() {});
			} catch(\Exception $e) {
				$message = $e->getMessage();
			} finally {
				\Package::setObservers($observers);
				\portabilityFollowFixture\PortabilityObserverLib::$follows = [];
			}

			if($module === 'structure\\Member') {
				$this->assertEquals(NULL, $message, 'un suivi sur '.$case.' que sa colonne `structure` borne part');
			} else {
				$this->assertEquals('Module '.$module.' follows a line and is not bound by its structure', $message, 'un suivi sur '.$case.' refuse l\'archive');
			}

		}

	}

	/**
	 * Une déclaration de la portabilité qui ne s'appliquerait pas est relevée : colonne absente, module qui ne part
	 * pas, colonne hors de la liste positive de son module.
	 */
	public function testPortabilityPropertiesChecked(): void {

		$declaration = [ExportLib::ROLE_EMPTY, NULL, 'cas'];

		$this->assertEquals([], ExportLib::checkPortabilityProperties(['series\Task' => ['plannedUsers' => $declaration]]), 'une colonne d\'un module qui part s\'applique');
		$this->assertEquals([], ExportLib::checkPortabilityProperties(['user\User' => ['ping' => $declaration]]), 'une colonne de la liste positive s\'applique');

		$this->assertEquals(
			['series\Task::absent', 'nowhere\Module::ip', 'dev\Error::message', 'user\User::email'],
			ExportLib::checkPortabilityProperties([
				'series\Task' => ['absent' => $declaration],
				'nowhere\Module' => ['ip' => $declaration],
				'dev\Error' => ['message' => $declaration],
				'user\User' => ['email' => $declaration],
			]),
			'colonne absente, module absent, module qui ne part pas, colonne hors de la liste positive'
		);

	}

	/**
	 * Hors de la portabilité, un renvoi orphelin qui ne peut pas partir vide arrête l'export, comme avant.
	 */
	public function testOrphanStopsOutsidePortability(): void {

		$state = ['structure' => 1, 'ranks' => ['series\Task' => ExportLib::RANK_STRUCTURE], 'ids' => ['series\Task' => []], 'idsReference' => [], 'references' => []];
		$column = ['property' => 'p', 'type' => 'element32', 'role' => ExportLib::ROLE_ELEMENT, 'target' => 'series\Task', 'null' => FALSE, 'default' => NULL];

		$message = NULL;

		try {
			ExportLib::getValue('series\Comment', $column, ['p' => '12'], $state);
		} catch(\Exception $e) {
			$message = $e->getMessage();
		}

		$this->assertEquals('Property series\Comment::p refers to line #12, which is not exported, and cannot leave empty', $message, 'le renvoi orphelin arrête l\'export');

		$state['skippable'] = ['series\Comment' => TRUE];
		$state['skip'] = FALSE;

		$this->assertEquals(NULL, ExportLib::getValue('series\Comment', $column, ['p' => '12'], $state), 'sous la portabilité, la valeur part vide');
		$this->assertTrue($state['skip'], 'et la ligne est marquée pour être écartée');

	}

	/** @return string[] */
	private function getProperties(array $modules, string $module): array {
		return array_column($modules[$module]['columns'] ?? [], 0);
	}

	private function getRole(array $modules, string $module, string $property): ?string {

		foreach($modules[$module]['columns'] ?? [] as [$name, , $role]) {

			if($name === $property) {
				return $role;
			}

		}

		return NULL;

	}

	private function assertRefused(\structure\Structure $eStructure, \user\User $eUser, string $expected, string $case): void {

		$parts = 0;
		$begun = FALSE;
		$message = NULL;

		try {
			ExportLib::exportPortability($eStructure, $eUser, function() use(&$begun) {
				$begun = TRUE;
			}, function() use(&$parts) {
				$parts++;
			});
		} catch(\Exception $e) {
			$message = $e->getMessage();
		}

		$this->assertEquals($expected, $message, $case.' ne reçoit pas la structure');
		$this->assertFalse($begun, $case.' : aucune tête n\'est remise');
		$this->assertEquals(0, $parts, $case.' : aucune part n\'est remise');

	}

	private function getStructure(string $type = \structure\Structure::PRODUCER, ?string $producerType = \structure\Structure::REAL, string $status = \structure\Structure::ACTIVE): \structure\Structure {

		return new \structure\Structure([
			'type' => $type,
			'producerType' => $producerType,
			'status' => $status,
		]);

	}

}
?>
