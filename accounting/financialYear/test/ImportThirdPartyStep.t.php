<?php
namespace financialYear;

/**
 * L'étape Tiers de l'import d'un FEC, avant toute écriture : le libellé de tiers d'une ligne
 * (ImportLib::getThirdPartyLabel()), son relevé au dépôt, les groupes que l'étape pose
 * (getLotThirdParties()), leurs réponses proposées (getLotAnswers()) et leur validation
 * (buildLotThirdParties()), qui sert « Continuer » et le lancement.
 *
 * Les tiers du décor sont créés dans la transaction du test, nommés `zzStepAi …`.
 *
 * Lancement : dev/test package=financialYear file=ImportThirdPartyStep
 */
class ImportThirdPartyStepTest extends \account\AccountingTest {

	const HEADER = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit";

	public function setUp(): void {

		parent::setUp();

		// extractRules() lit la configuration de la structure, que la sélection du harnais ne porte pas.
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

	}

	public function testLabel(): void {

		$this->assertEquals('zzStepAi Agribio', ImportLib::getThirdPartyLabel('4010000', 'Fournisseurs', 'AGRI', ' zzStepAi Agribio '), 'CompAuxLib d\'abord');
		$this->assertEquals('AGRI', ImportLib::getThirdPartyLabel('4010000', 'Fournisseurs', ' AGRI', ''), 'CompAuxNum sans CompAuxLib');
		$this->assertEquals('zzStepAi Client Un', ImportLib::getThirdPartyLabel('41100012', 'zzStepAi Client Un', '', ''), 'le libellé d\'un sous-compte de 411');
		$this->assertEquals('zzStepAi Garage', ImportLib::getThirdPartyLabel('401GAR', 'zzStepAi Garage', '', ''), 'un sous-compte alphanumérique');
		$this->assertEquals(NULL, ImportLib::getThirdPartyLabel('40100000', 'Fournisseurs', '', ''), 'le collectif seul ne nomme personne');
		$this->assertEquals(NULL, ImportLib::getThirdPartyLabel('401', 'Fournisseurs', '', ''), 'le collectif à trois chiffres non plus');
		$this->assertEquals(NULL, ImportLib::getThirdPartyLabel('41100012', '', '', ''), 'un sous-compte sans libellé');
		$this->assertEquals(NULL, ImportLib::getThirdPartyLabel('60100000', 'zzStepAi Achats', 'AGRI', 'zzStepAi Agribio'), 'une charge ne reçoit pas de tiers');
		$this->assertEquals(NULL, ImportLib::getThirdPartyLabel('4040000', 'zzStepAi Immos', 'AGRI', 'zzStepAi Agribio'), '404 n\'est ni 401 ni 411');

	}

	public function testGeneric(): void {

		$this->assertTrue(ImportLib::isThirdPartyGeneric('Fournisseurs divers'));
		$this->assertTrue(ImportLib::isThirdPartyGeneric('CLIENTS - ATTENTE'));
		$this->assertTrue(ImportLib::isThirdPartyGeneric('00012345'), 'un CompAuxNum fait de chiffres');
		$this->assertTrue(ImportLib::isThirdPartyGeneric('AB'), 'aucun mot retenu');
		$this->assertEquals(FALSE, ImportLib::isThirdPartyGeneric('Banque Agribio'), 'un mot qui nomme quelqu\'un');

	}

	/**
	 * getNameKey() rend la règle que la reprise appliquait par sa closure, et qu'elle applique par cette
	 * clé : mêmes mots, ou mêmes lettres une fois les mots collés, un chiffre valant une espace
	 * (Reprise.l.php, reconnaissance d'un tiers existant). L'étape Tiers de l'import y ajoute les
	 * nombres du nom.
	 */
	public function testNameKeyMatchesRepriseRule(): void {

		$words = function(string $name): array {
			$list = array_unique(\thirdParty\ThirdPartyLib::normalizeName($name));
			sort($list);
			return $list;
		};

		$names = ['BIO COOP', 'BIOCOOP', 'Coop Bio', 'Biocoop Checy', 'COOP DU VAL', 'COOPERATIVE VAL', 'Agribio Conseil', 'Conseil Agribio', 'Agri Bio Conseil', 'SARL Dupont', 'Dupont', 'Élevage Martin', 'elevage martin', 'AB', '12345'];

		$cases = 0;

		foreach($names as $name1) {

			foreach($names as $name2) {

				$words1 = $words($name1);
				$words2 = $words($name2);

				$expected = ($words1 !== [] and ($words1 === $words2 or implode('', $words1) === implode('', $words2)));
				$actual = (\thirdParty\ThirdPartyLib::getNameKey($name1) !== '' and \thirdParty\ThirdPartyLib::getNameKey($name1) === \thirdParty\ThirdPartyLib::getNameKey($name2));

				$this->assertEquals($expected, $actual, $name1.' / '.$name2);
				$cases++;

			}

		}

		$this->assertEquals(count($names) ** 2, $cases);
		$this->assertEquals('', \thirdParty\ThirdPartyLib::getNameKey('12 AB'), 'un nom sans mot retenu a une clé vide');

	}

	/** Le relevé au dépôt, que getLot() refait pour un fichier déposé avant l'étape. */
	public function testExtractRules(): void {

		$eImport = $this->createImport([
			'ACH|Achats|1|20260310|60100000|Achats|||F1|20260310|zzStepAi charge|30,00|0,00',
			'ACH|Achats|1|20260310|40100000|Fournisseurs|AGRI|zzStepAi Agribio|F1|20260310|zzStepAi tiers|0,00|10,00',
			'ACH|Achats|1|20260310|40100000|Fournisseurs|||F1|20260310|zzStepAi collectif|0,00|10,00',
			'ACH|Achats|1|20260310|401AGRI|zzStepAi Agribio|||F1|20260310|zzStepAi sous-compte|0,00|10,00',
			'VEN|Ventes|2|20260311|41100000|Clients|12345||V1|20260311|zzStepAi client|50,00|0,00',
			'VEN|Ventes|2|20260311|70100000|Ventes|||V1|20260311|zzStepAi produit|0,00|50,00',
		]);

		$rules = ImportLib::extractRules($this->eStructure, $eImport, $this->financialYearByYear('2026'));

		$this->assertEquals([
			'zzStepAi Agribio' => ['fournisseur' => 2, 'client' => 0, 'auxiliaire' => ['fournisseur' => 1, 'client' => 0]],
			'12345' => ['fournisseur' => 0, 'client' => 1, 'auxiliaire' => ['fournisseur' => 0, 'client' => 1]],
		], $rules['libellesTiers'], 'deux libellés, le collectif sans nom écarté');

		$eImport['rules'] = ['journaux' => [], 'comptes' => [], 'paiements' => [], 'controles' => ['ecritures' => 1, 'desequilibrees' => ['count' => 0, 'items' => []]]];
		$eImport['status'] = Import::FEEDBACK_REQUESTED;
		Import::model()->update($eImport, ['rules' => $eImport['rules'], 'status' => $eImport['status']]);

		$cImport = ImportLib::getLot();

		$this->assertEquals($rules['libellesTiers'], $cImport[$eImport['id']]['rules']['libellesTiers'], 'un fichier sans relevé le reçoit à la lecture du lot');

	}

	/**
	 * Groupes : mêmes mots sous deux libellés, ordre par lignes puis par nom, lignes à CompAuxNum
	 * écartées à l'engagement, comptées en trésorerie.
	 */
	public function testGroups(): void {

		$labels = [
			'zzStepAi Coop du Val' => $this->count(3, 0),
			'ZZSTEPAI COOP DU VAL' => $this->count(1, 0),
			'zzStepAi Client Un' => $this->count(0, 2),
			'zzStepAi Auxiliaire' => $this->count(2, 5, 2, 5),
			'Fournisseurs divers' => $this->count(1, 0),
			'4012' => $this->count(1, 1),
		];

		$thirdParties = ImportLib::getLotThirdParties(new \Collection([$this->lotImport($labels, FinancialYear::ACCRUAL)]));

		$this->assertEquals(0, $thirdParties['hidden']);

		$groups = array_values($thirdParties['groups']);

		$this->assertEquals(4, count($groups), 'cinq libellés à poser en quatre groupes, l\'auxiliaire étant pris par son numéro');
		$this->assertEquals('zzStepAi Coop du Val', $groups[0]['name'], 'le groupe qui porte le plus de lignes d\'abord, nommé par son libellé le plus fréquent');
		$this->assertEquals(['zzStepAi Coop du Val', 'ZZSTEPAI COOP DU VAL'], $groups[0]['labels']);
		$this->assertEquals([4, 4, 0], [$groups[0]['lines'], $groups[0]['supplier'], $groups[0]['customer']]);
		$this->assertTrue($groups[1]['name'] === 'zzStepAi Client Un' or $groups[1]['name'] === '4012', 'deux lignes chacun');
		$this->assertEquals('Fournisseurs divers', $groups[3]['name']);
		$this->assertTrue($groups[3]['isGeneric']);
		$this->assertTrue(array_find($groups, fn($group) => $group['name'] === '4012')['isGeneric'], 'un libellé fait de chiffres, relu en texte');

		$this->assertEquals(['4012', 'zzStepAi Client Un'], [$groups[1]['name'], $groups[2]['name']], 'à lignes égales, l\'ordre du nom');

		$thirdPartiesCash = ImportLib::getLotThirdParties(new \Collection([$this->lotImport($labels, FinancialYear::CASH)]));

		$this->assertEquals(5, count($thirdPartiesCash['groups']), 'en trésorerie, l\'auxiliaire est posé aussi');

	}

	/** Deux fichiers du lot qui portent le même libellé posent une question, avec les lignes des deux. */
	public function testGroupsAcrossFiles(): void {

		$thirdParties = ImportLib::getLotThirdParties(new \Collection([
			$this->lotImport(['zzStepAi Deux Fichiers' => $this->count(2, 0)], FinancialYear::CASH),
			$this->lotImport(['ZZSTEPAI DEUX FICHIERS' => $this->count(0, 3)], FinancialYear::CASH),
		]))['groups'];

		$this->assertEquals(1, count($thirdParties));
		$this->assertEquals([5, 2, 3], [first($thirdParties)['lines'], first($thirdParties)['supplier'], first($thirdParties)['customer']]);
		$this->assertEquals('ZZSTEPAI DEUX FICHIERS', first($thirdParties)['name'], 'le libellé qui porte le plus de lignes, tous fichiers confondus');

	}

	/** Au-delà de la borne, les groupes qui portent le moins de lignes ne sont pas posés. */
	public function testGroupsMax(): void {

		$max = FinancialYearSetting::IMPORT_THIRD_PARTY_GROUPS_MAX;
		$labels = [];

		for($i = 0; $i < $max + 3; $i++) {
			$labels['zzStepAi Tiers '.$this->letters($i)] = $this->count(($i === $max + 2) ? 1000 : 1, 0);
		}

		$thirdParties = ImportLib::getLotThirdParties(new \Collection([$this->lotImport($labels, FinancialYear::CASH)]));

		$this->assertEquals($max, count($thirdParties['groups']));
		$this->assertEquals(3, $thirdParties['hidden']);
		$this->assertEquals('zzStepAi Tiers '.$this->letters($max + 2), first($thirdParties['groups'])['name'], 'le dernier libellé, qui porte le plus de lignes, reste posé');

		$again = ImportLib::getLotThirdParties(new \Collection([$this->lotImport(array_reverse($labels, TRUE), FinancialYear::CASH)]));

		$this->assertEquals(array_keys($thirdParties['groups']), array_keys($again['groups']), 'le même ordre quel que soit celui du fichier');

	}

	/**
	 * À lignes égales, l'ordre du nom à la collation près, quel que soit celui des clés : la coupe à la
	 * borne écarte les derniers noms, pas des libellés tirés au hasard.
	 */
	public function testGroupsOrderByName(): void {

		$names = ['zzStepAi Ostanel', 'zzStepAi abrelier', 'zzStepAi Émeraude', 'zzStepAi Turalis', 'zzStepAi Gisoran', 'zzStepAi Moracis'];

		$thirdParties = ImportLib::getLotThirdParties(new \Collection([$this->lotImport(array_fill_keys($names, $this->count(1, 0)), FinancialYear::CASH)]));

		$this->assertEquals(
			['zzStepAi abrelier', 'zzStepAi Émeraude', 'zzStepAi Gisoran', 'zzStepAi Moracis', 'zzStepAi Ostanel', 'zzStepAi Turalis'],
			array_column(array_values($thirdParties['groups']), 'name')
		);

	}

	/**
	 * Deux libellés qui ne diffèrent que par un nombre nomment deux tiers, et un libellé ne se rapproche
	 * pas d'un tiers existant qui n'a pas ses nombres. La reprise en ligne de commande garde sa clé.
	 */
	public function testNumbersSeparate(): void {

		$eThirdPartyNumber = $this->createThirdParty('zzStepAi Quelanais Matériel 346');
		$eThirdPartyNeighbour = $this->createThirdParty('zzStepAi Tessalec Emballages 504');

		$thirdParties = ImportLib::getLotThirdParties(new \Collection([$this->lotImport([
			'zzStepAi Coop 1' => $this->count(3, 0),
			'ZZSTEPAI COOP 1' => $this->count(1, 0),
			'zzStepAi Coop 2' => $this->count(2, 0),
			'zzStepAi Quelanais Matériel' => $this->count(1, 0),
			'zzStepAi-Tessalec Emballages 504' => $this->count(1, 0),
			'00412' => $this->count(1, 0),
		], FinancialYear::CASH)]))['groups'];

		$this->assertEquals(['zzStepAi Coop 1', 'ZZSTEPAI COOP 1'], $this->group($thirdParties, 'zzStepAi Coop 1')['labels'], 'le même nombre se groupe');
		$this->assertEquals(['zzStepAi Coop 2'], $this->group($thirdParties, 'zzStepAi Coop 2')['labels'], 'un autre nombre, un autre groupe');
		$this->assertTrue($this->group($thirdParties, 'zzStepAi Quelanais Matériel')['eThirdParty']->empty(), 'un tiers existant qui a un nombre de plus n\'est pas proposé');
		$this->assertTrue($eThirdPartyNeighbour->is($this->group($thirdParties, 'zzStepAi-Tessalec Emballages 504')['eThirdParty']), 'les mêmes mots et les mêmes nombres sous un autre nom');
		$this->assertTrue($this->group($thirdParties, '00412')['isGeneric'], 'un libellé tout en chiffres reste générique');

		$this->assertEquals(\thirdParty\ThirdPartyLib::getNameKey('zzStepAi Coop 1'), \thirdParty\ThirdPartyLib::getNameKey('zzStepAi Coop 2'), 'la clé de la reprise ignore toujours les nombres');
		$this->assertEquals(\thirdParty\ThirdPartyLib::getNameKey($eThirdPartyNumber['name']), \thirdParty\ThirdPartyLib::getNameKey('zzStepAi Quelanais Matériel'));

	}

	/**
	 * Le tiers du même nom ne laisse que le rattachement, posé d'avance. Celui aux mêmes mots sous un autre
	 * nom n'est que proposé dans le champ : « Créer » reste la réponse posée d'avance.
	 */
	public function testExistingThirdParties(): void {

		$eThirdPartySame = $this->createThirdParty('zzStepAi Agribio Conseil');
		$eThirdPartyWords = $this->createThirdParty('zzStepAi Bio Coop');

		$thirdParties = ImportLib::getLotThirdParties(new \Collection([$this->lotImport([
			'ZZSTEPAI AGRIBIO CONSEIL' => $this->count(2, 0),
			'zzStepAi Biocoop' => $this->count(1, 0),
			'zzStepAi Nouveau Tiers' => $this->count(0, 1),
			'Clients divers' => $this->count(0, 1),
		], FinancialYear::CASH)]))['groups'];

		$same = $this->group($thirdParties, 'ZZSTEPAI AGRIBIO CONSEIL');
		$words = $this->group($thirdParties, 'zzStepAi Biocoop');

		$this->assertTrue($same['isSameName'], 'le même nom à la casse près');
		$this->assertEquals($eThirdPartySame['id'], $same['eThirdParty']['id']);
		$this->assertEquals(FALSE, $words['isSameName']);
		$this->assertEquals($eThirdPartyWords['id'], $words['eThirdParty']['id'], 'les mêmes lettres une fois collées');

		$answers = ImportLib::getLotAnswers(new \Collection(), [], [], [], $thirdParties, [], []);

		$this->assertEquals('attach', $answers['thirdParties'][$this->key($thirdParties, 'ZZSTEPAI AGRIBIO CONSEIL')]);
		$this->assertEquals('create', $answers['thirdParties'][$this->key($thirdParties, 'zzStepAi Biocoop')], 'un autre nom se crée d\'avance');
		$this->assertEquals('create', $answers['thirdParties'][$this->key($thirdParties, 'zzStepAi Nouveau Tiers')]);
		$this->assertEquals('none', $answers['thirdParties'][$this->key($thirdParties, 'Clients divers')], 'un libellé générique se propose sans tiers');
		$this->assertEquals($eThirdPartyWords['id'], $answers['thirdPartiesAttached'][$this->key($thirdParties, 'zzStepAi Biocoop')]['id'], 'le champ du rattachement porte le tiers proposé');
		$this->assertEquals($eThirdPartySame['id'], $answers['thirdPartiesAttached'][$this->key($thirdParties, 'ZZSTEPAI AGRIBIO CONSEIL')]['id'], 'le champ dit à quel tiers le même nom se rattache');

		$fw = new \FailWatch();
		ImportLib::buildLotThirdParties($thirdParties, ['tiers' => [$this->key($thirdParties, 'ZZSTEPAI AGRIBIO CONSEIL') => 'create'] + $this->answerAll($thirdParties, 'none')]);
		$this->assertEquals(1, $fw->count());
		$this->assertTrue($fw->has('Import::thirdParty.check'), 'créer un nom que l\'index refuserait n\'est pas une réponse');

	}

	/** Les groupes du serveur font la validation, jamais les clés postées. */
	public function testBuild(): void {

		$eThirdParty = $this->createThirdParty('zzStepAi Existant');

		$long = 'zzStepAi '.str_repeat('Long ', 80);

		$thirdParties = ImportLib::getLotThirdParties(new \Collection([$this->lotImport([
			'zzStepAi Créé' => $this->count(1, 0),
			'zzStepAi Rattaché' => $this->count(1, 0),
			'zzStepAi Écarté' => $this->count(1, 0),
			$long => $this->count(1, 0),
		], FinancialYear::CASH)]))['groups'];

		$keyCreated = $this->key($thirdParties, 'zzStepAi Créé');
		$keyAttached = $this->key($thirdParties, 'zzStepAi Rattaché');
		$keyNone = $this->key($thirdParties, 'zzStepAi Écarté');
		$keyLong = array_key_last(array_filter($thirdParties, fn($group) => str_starts_with($group['name'], 'zzStepAi Long')));

		$this->assertEquals(\thirdParty\ThirdParty::model()->getPropertyRange('name')[1], mb_strlen($thirdParties[$keyLong]['name']), 'le nom proposé est coupé à la longueur du nom');

		$input = [
			'tiers' => [$keyCreated => 'create', $keyAttached => 'attach', $keyNone => 'none', $keyLong => 'create', 'ffffffff' => 'create'],
			'tiersExistant' => [$keyAttached => (string)$eThirdParty['id'], 'ffffffff' => '1'],
		];

		$fw = new \FailWatch();
		$choices = ImportLib::buildLotThirdParties($thirdParties, $input);

		$this->assertTrue($fw->ok(), 'toutes les réponses sont données : '.json_encode($fw->get(), JSON_UNESCAPED_UNICODE));
		$this->assertEquals(['nom' => 'zzStepAi Créé', 'id' => NULL], $choices[$keyCreated]);
		$this->assertEquals(['nom' => 'zzStepAi Existant', 'id' => $eThirdParty['id']], $choices[$keyAttached]);
		$this->assertEquals(FALSE, isset($choices[$keyNone]), 'sans tiers, aucune réponse gardée');
		$this->assertEquals(FALSE, isset($choices['ffffffff']), 'une clé postée qui ne désigne aucun groupe n\'est pas lue');
		$this->assertEquals($thirdParties[$keyLong]['name'], $choices[$keyLong]['nom']);

		foreach([
			'sans réponse' => [],
			'hors des trois' => ['tiers' => [$keyCreated => 'merge']],
			'non scalaire' => ['tiers' => [$keyCreated => ['create']]],
			'tableau à la place des réponses' => ['tiers' => 'create'],
		] as $case => $input) {

			$fw = new \FailWatch();
			ImportLib::buildLotThirdParties([$keyCreated => $thirdParties[$keyCreated]], $input);

			$this->assertEquals(1, $fw->count(), $case);
			$this->assertTrue($fw->has('Import::thirdParty.check'), $case);

		}

		foreach([
			'sans tiers choisi' => [],
			'un id inconnu' => [$keyAttached => '999999999'],
			'un id qui n\'est pas un nombre' => [$keyAttached => $eThirdParty['id'].' OR 1'],
			'un id non scalaire' => [$keyAttached => [$eThirdParty['id']]],
		] as $case => $attached) {

			$fw = new \FailWatch();
			ImportLib::buildLotThirdParties([$keyAttached => $thirdParties[$keyAttached]], ['tiers' => [$keyAttached => 'attach'], 'tiersExistant' => $attached]);

			$this->assertTrue($fw->has('Import::thirdParty.attach'), $case);

		}

	}

	private function answerAll(array $thirdParties, string $value): array {
		return array_map(fn() => $value, $thirdParties);
	}

	private function group(array $thirdParties, string $name): array {
		return array_find($thirdParties, fn($group) => $group['name'] === $name);
	}

	private function key(array $thirdParties, string $name): string {
		return (string)array_find_key($thirdParties, fn($group) => $group['name'] === $name);
	}

	private function count(int $supplier, int $customer, int $supplierAuxiliary = 0, int $customerAuxiliary = 0): array {
		return ['fournisseur' => $supplier, 'client' => $customer, 'auxiliaire' => ['fournisseur' => $supplierAuxiliary, 'client' => $customerAuxiliary]];
	}

	/** Un nom de lettres seules, que normalizeName() garde en entier : un chiffre y couperait le mot. */
	private function letters(int $i): string {

		$letters = '';

		do {
			$letters = chr(ord('a') + $i % 26).$letters;
			$i = intdiv($i, 26) - 1;
		} while($i >= 0);

		return 'x'.$letters.'x';

	}

	private function lotImport(array $labels, string $accountingType): Import {

		return new Import([
			'rules' => ['libellesTiers' => $labels],
			'eFinancialYearPlan' => new FinancialYear(['accountingType' => $accountingType]),
		]);

	}

	private function createThirdParty(string $name): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty(['name' => $name]);
		\thirdParty\ThirdPartyLib::create($eThirdParty, match: FALSE);

		return $eThirdParty;

	}

	private function createImport(array $lines): Import {

		$eImport = new Import([
			'financialYear' => $this->financialYearByYear('2026'),
			'filename' => 'zzStepAi.txt',
			'status' => Import::CREATED,
			'financialYearStatus' => NULL,
			'content' => self::HEADER."\n".implode("\n", $lines),
			'rules' => [],
			'warningOpening' => FALSE,
			'warningResume' => FALSE,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		Import::model()->insert($eImport);

		return $eImport;

	}

}
?>
