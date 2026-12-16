<?php
namespace taxReturn;

/**
 * Les saisies de la liasse fiscale (incrément 3) : ce qui s'enregistre (R67), ce que la validation
 * refuse (R69, CL-110, V1), et ce que le calcul de la section B en fait une fois relues (R68).
 *
 * Le calcul lui-même est couvert sans base par Result ; ce fichier vérifie le trajet
 * d'une saisie jusqu'à lui, dans la transaction d'AccountingTest.
 *
 * Lancement : dev/test package=taxReturn file=Entry
 */
class EntryTest extends \account\AccountingTest {

	const YEAR = '2025';

	/**
	 * Une saisie porte son auteur (`createdBy`, `updatedBy`, R77), et le CLI n'a personne de connecté.
	 */
	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getAdministrator());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	/** R67, R68 : une case saisie manuellement garde la valeur calculée qu'elle remplace, et la seconde saisie remplace la première. */
	public function testManualCaseKeepsItsComputedValue(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$this->saveCase($eFinancialYear, 'FM', 1200, 1000);

		$saved = EntryLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(1200, $saved['entries']['FM']['value'], 'la valeur saisie');
		$this->assertEquals(1000, $saved['entries']['FM']['computed'], 'la valeur calculée au moment de la saisie');

		$this->saveCase($eFinancialYear, 'FM', 1300, 1100);

		$this->assertEquals(1, $this->countEntries($eFinancialYear, 'FM'), 'une seule ligne par case (CL-105)');

		$saved = EntryLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(1300, $saved['entries']['FM']['value'], 'la dernière saisie l\'emporte');
		$this->assertEquals(1100, $saved['entries']['FM']['computed'], 'avec la valeur calculée de son moment');

		$result = $this->compute($saved, 1000);

		$this->assertEquals(TRUE, $result['cases']['FM']['isManual'], 'la case relue est saisie manuellement');
		$this->assertEquals(['from' => 1100, 'to' => 1000], $result['cases']['FM']['changed'], 'et signale le calcul qui a changé depuis');

	}

	/** R67 : une case saisie n'a pas de valeur calculée, même si l'appelant en passe une. */
	public function testEnteredCaseHasNoComputedValue(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$this->saveCase($eFinancialYear, 'FO', 450, 999);
		$this->saveCase($eFinancialYear, 'HA', 2.5, NULL);
		$this->saveCase($eFinancialYear, 'CO', 3000, NULL);

		$saved = EntryLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(450, $saved['entries']['FO']['value'], 'la case saisie');
		$this->assertEquals(NULL, $saved['entries']['FO']['computed'], 'sans valeur calculée');
		$this->assertEquals(2.5, $saved['entries']['HA']['value'], 'l\'effectif moyen garde sa décimale (R69)');
		$this->assertEquals(3000, $saved['entries']['CO']['value'], 'une case à renseigner de l\'incrément 1 se saisit (V7)');

		$result = $this->compute($saved, NULL);

		$this->assertEquals(450, $result['cases']['FO']['value'], 'le calcul lit la case saisie');
		$this->assertEquals(FALSE, $result['cases']['FO']['isManual'], 'qui n\'est pas une saisie manuelle');

	}

	/** Y7 : saisir FS efface la saisie de FT, et l'inverse ; les autres cases restent. */
	public function testOppositeIsReset(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$this->saveCase($eFinancialYear, 'FT', 800, 1000);
		$this->saveCase($eFinancialYear, 'FN', 450, NULL);
		$this->saveCase($eFinancialYear, 'FS', 500, NULL);

		$this->assertEquals(['FN', 'FS'], $this->sorted(array_keys(EntryLib::getByFinancialYear($eFinancialYear)['entries'])), 'FS saisie efface FT, FN reste');

		$this->saveCase($eFinancialYear, 'FT', 300, NULL);

		$this->assertEquals(['FN', 'FT'], $this->sorted(array_keys(EntryLib::getByFinancialYear($eFinancialYear)['entries'])), 'FT saisie efface FS');

	}

	private function sorted(array $values): array {
		sort($values);
		return $values;
	}

	/** R66, R70 : rendre une case au calcul, ou la vider, la supprime. */
	public function testResetRemovesTheEntry(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$this->saveCase($eFinancialYear, 'FM', 1200, 1000);
		$this->saveCase($eFinancialYear, 'FN', 450, NULL);

		EntryLib::reset($eFinancialYear, 'FM');
		EntryLib::reset($eFinancialYear, 'FN');
		EntryLib::reset($eFinancialYear, 'FO');

		$saved = EntryLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals([], $saved['entries'], 'plus aucune saisie, et une case jamais saisie se vide sans erreur');

		$result = $this->compute($saved, 1000);

		$this->assertEquals(1000, $result['cases']['FM']['value'], 'FM revient au calcul');
		$this->assertEquals(NULL, $result['cases']['FN']['value'], 'FN redevient à renseigner');

	}

	/** R58, R67 : une ligne libre et une ligne pré-calculée saisie manuellement vivent côte à côte dans FP, sans toucher la case FP. */
	public function testLinesOfAGroup(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$eEntry = new Entry(['financialYear' => $eFinancialYear]);

		$fw = new \FailWatch();
		$eEntry->build(EntryLib::getPropertiesCreate(), ['code' => 'FP', 'label' => 'Amendes', 'value' => '300']);
		$this->assertEquals(TRUE, $fw->ok(), 'une ligne libre de FP se construit');

		EntryLib::create($eEntry);

		$eEntryLine = new Entry(['financialYear' => $eFinancialYear]);
		$eEntryLine->build(['code', 'key', 'value'], ['code' => 'FP', 'key' => ResultLib::LONG_LOSS, 'value' => '800']);
		EntryLib::saveLine($eEntryLine, 500);

		$saved = EntryLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals([], $saved['entries'], 'aucune case');
		$this->assertEquals(2, count($saved['lines']['FP']), 'deux lignes dans FP');

		$result = $this->compute($saved, NULL, -500);

		[$lineLoss, $lineReported, $lineDepReported, $lineFree] = $result['lines']['FP'];

		$this->assertEquals(ResultLib::LONG_LOSS, $lineLoss['key'], 'la ligne pré-calculée d\'abord');
		$this->assertEquals(800, $lineLoss['value'], 'la moins-value saisie manuellement');
		$this->assertEquals(NULL, $lineLoss['changed'], 'calculée à 500 comme au moment de la saisie');
		$this->assertEquals([ResultLib::SHORT_REPORTED, NULL], [$lineReported['key'], $lineReported['value']], 'puis la ligne fixe des fractions rapportées, vide (e4)');
		$this->assertEquals([ResultLib::DEP_REPORTED, NULL], [$lineDepReported['key'], $lineDepReported['value']], 'puis la ligne fixe des déductions réintégrées, vide');
		$this->assertEquals('Amendes', $lineFree['label'], 'puis la ligne libre et son libellé');
		$this->assertEquals(1100, $result['cases']['FP']['value'], 'FP en fait la somme');

		$eEntry['label'] = 'Amendes et pénalités';
		EntryLib::update($eEntry, ['label']);

		$saved = EntryLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals('Amendes et pénalités', $saved['lines']['FP'][0]['label'], 'le libellé modifié');

		EntryLib::delete($eEntry);

		$saved = EntryLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals([ResultLib::LONG_LOSS], array_column($saved['lines']['FP'], 'key'), 'la ligne libre supprimée, la pré-calculée reste');

	}

	/** R69, CL-110 : la modification d'une ligne ne reconstruit pas son code, et refuse pourtant un montant décimal ou un libellé vide. */
	public function testLineUpdateValidation(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$eEntry = new Entry(['financialYear' => $eFinancialYear]);
		$eEntry->build(EntryLib::getPropertiesCreate(), ['code' => 'FR', 'label' => 'Indemnités journalières', 'value' => '640']);
		EntryLib::create($eEntry);

		$fw = new \FailWatch();
		$eEntry->build(EntryLib::getPropertiesUpdate(), ['label' => 'Indemnités journalières', 'value' => '640.5']);
		$this->assertEquals(TRUE, $fw->has('Entry::value.integer'), 'un montant décimal refusé à la modification');

		$fw = new \FailWatch();
		$eEntry->build(EntryLib::getPropertiesUpdate(), ['label' => '', 'value' => '640']);
		$this->assertEquals(TRUE, $fw->has('Entry::label.empty'), 'un libellé vide refusé à la modification');

		$fw = new \FailWatch();
		$eEntry->build(EntryLib::getPropertiesUpdate(), ['label' => 'IJ MSA', 'value' => '700']);
		$this->assertEquals(TRUE, $fw->ok(), 'une modification valide se construit');

		EntryLib::update($eEntry, EntryLib::getPropertiesUpdate());

		$saved = EntryLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(['IJ MSA', 700], [$saved['lines']['FR'][0]['label'], $saved['lines']['FR'][0]['value']], 'le libellé et le montant modifiés');

	}

	/** R58, R59, R60 : une ligne du cadre C fait HK, puis la ligne pré-calculée de FP ; la reprendre au calcul supprime la saisie. */
	public function testProvisionsLineMakesHkAndFp(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$eEntry = new Entry(['financialYear' => $eFinancialYear]);
		$eEntry->build(EntryLib::getPropertiesCreate(), ['code' => ResultLib::PROVISIONS, 'label' => 'CSG non déductible et CRDS', 'value' => '1240']);
		EntryLib::create($eEntry);

		$result = $this->compute(EntryLib::getByFinancialYear($eFinancialYear), NULL);

		$this->assertEquals(1240, $result['cases']['HK']['value'], 'HK reprend le total du cadre C');
		$this->assertEquals(1240, ResultLib::getPrecomputedLine($result, 'FP', ResultLib::NOT_DEDUCTIBLE)['value'], 'la ligne pré-calculée de FP aussi');
		$this->assertEquals(1240, $result['cases']['FP']['value'], 'FP en fait la somme');
		$this->assertEquals(11240, $result['cases']['FS']['value'], 'et le bénéfice fiscal la réintègre');

		$eEntryLine = new Entry(['financialYear' => $eFinancialYear]);
		$eEntryLine->build(['code', 'key', 'value'], ['code' => 'FP', 'key' => ResultLib::NOT_DEDUCTIBLE, 'value' => '1000']);
		EntryLib::saveLine($eEntryLine, 1240);

		$result = $this->compute(EntryLib::getByFinancialYear($eFinancialYear), NULL);

		$this->assertEquals([1000, TRUE], [$result['cases']['FP']['value'], ResultLib::getPrecomputedLine($result, 'FP', ResultLib::NOT_DEDUCTIBLE)['isManual']], 'la ligne saisie manuellement l\'emporte dans FP');

		EntryLib::reset($eFinancialYear, 'FP', ResultLib::NOT_DEDUCTIBLE);

		$result = $this->compute(EntryLib::getByFinancialYear($eFinancialYear), NULL);

		$this->assertEquals(1240, $result['cases']['FP']['value'], 'revenue au calcul');
		$dependents = ResultLib::getLineDependents(ResultLib::PROVISIONS);
		sort($dependents);

		$this->assertEquals(['FP', 'FS', 'FT', 'HK', 'HN', 'HO', 'HP'], $dependents, 'un geste sur le cadre C renvoie HK, FP, HN et les totaux');

	}

	/** R69, CL-110, V1 : ce que la validation refuse, chacun sous le nom qui choisit son message. */
	public function testValidation(): void {

		$this->assertRefused(['code', 'value'], ['code' => 'FK', 'value' => '10'], 'Entry::code.check', 'FK ne se saisit pas (V1)');
		$this->assertRefused(['code', 'value'], ['code' => 'ZZ', 'value' => '10'], 'Entry::code.check', 'un code inconnu');
		$this->assertRefused(['code', 'value'], ['code' => 'provisions', 'value' => '10'], 'Entry::code.check', 'le cadre C n\'est pas une case');
		$this->assertRefused(['code', 'label', 'value'], ['code' => 'FM', 'label' => 'Salaire', 'value' => '10'], 'Entry::code.check', 'FM n\'a pas de lignes');
		$this->assertRefused(['code', 'key', 'value'], ['code' => 'FP', 'key' => ResultLib::LONG_GAIN, 'value' => '10'], 'Entry::key.check', 'la plus-value n\'est pas une ligne de FP');
		$this->assertRefused(['code', 'label', 'value'], ['code' => 'FR', 'label' => '', 'value' => '10'], 'Entry::label.empty', 'une ligne libre sans libellé (CL-110)');
		$this->assertRefused(['code', 'value'], ['code' => 'FN', 'value' => '12.5'], 'Entry::value.integer', 'un montant en euros entiers');
		$this->assertRefused(['code', 'value'], ['code' => 'HB', 'hectares' => '1.5', 'ares' => '0'], 'Entry::value.area', 'une surface en hectares entiers');
		$this->assertRefused(['code', 'value'], ['code' => 'HB', 'hectares' => '1', 'ares' => '150'], 'Entry::value.area', 'des ares de 0 à 99');
		$this->assertRefused(['code', 'value'], ['code' => 'HB', 'hectares' => '-1', 'ares' => '0'], 'Entry::value.area', 'une surface négative');
		$this->assertRefused(['code', 'value'], ['code' => 'FN', 'value' => '-10'], 'Entry::value.positive', 'une réintégration négative se saisit en déduction');

		$this->assertAccepted(['code', 'workforce'], ['code' => 'HA', 'workforce' => '2.75'], 'l\'effectif moyen, moyenne de quatre trimestres, accepte deux décimales');
		$this->assertRefused(['code', 'workforce'], ['code' => 'HA', 'workforce' => '-1'], 'Entry::workforce.check', 'un effectif négatif');
		$this->assertRefused(['code', 'workforce'], ['code' => 'HA', 'workforce' => ''], 'Entry::workforce.empty', 'un effectif vide se retire, il ne s\'enregistre pas');
		$this->assertRefused(['code', 'value'], ['code' => 'FN', 'value' => 'douze'], 'Entry::value.integer', 'un montant qui n\'est pas un nombre');
		$this->assertRefused(['code', 'value'], ['code' => 'FN', 'value' => ['1']], 'Entry::value.integer', 'un montant posté en tableau se refuse au lieu de lever');
		$this->assertAccepted(['code', 'value'], ['code' => 'HC', 'hectares' => '', 'ares' => '40'], 'des ares sans hectares');
		$this->assertAccepted(['code', 'value'], ['code' => 'FN', 'value' => '0'], 'zéro est une valeur (R70)');
		$this->assertAccepted(['code', 'value'], ['code' => 'FS', 'value' => '1000'], 'un total se saisit manuellement (R66)');
		$this->assertAccepted(['code', 'key', 'value'], ['code' => 'FR', 'key' => ResultLib::LONG_GAIN, 'value' => '10'], 'la plus-value est une ligne de FR');
		$this->assertAccepted(['code', 'label', 'value'], ['code' => 'provisions', 'label' => 'DEP 2019', 'value' => '10'], 'une ligne libre du cadre C');

		$eEntryIndividual = new Entry(['financialYear' => new \financialYear\FinancialYear(['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL])]);
		$eEntryCompany = new Entry(['financialYear' => new \financialYear\FinancialYear(['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_AUTRE])]);

		$this->assertAccepted(['code', 'key', 'value'], ['code' => 'FP', 'key' => ResultLib::OPERATOR_DEBIT, 'value' => '300'], 'les frais financiers du compte de l\'exploitant d\'une entreprise individuelle', $eEntryIndividual);
		$this->assertRefused(['code', 'key', 'value'], ['code' => 'FP', 'key' => ResultLib::OPERATOR_DEBIT, 'value' => '300'], 'Entry::key.individual', 'une société n\'a pas de compte de l\'exploitant', $eEntryCompany);

		$this->assertAccepted(['code', 'value'], ['code' => ResultLib::VAT_LIABILITY, 'value' => '2'], 'un assujettissement partiel à la TVA');
		$this->assertRefused(['code', 'value'], ['code' => ResultLib::VAT_LIABILITY, 'value' => '3'], 'Entry::value.liability', 'l\'assujettissement à la TVA vaut 1 ou 2');
		$this->assertRefused(['code', 'value'], ['code' => ResultLib::VAT_LIABILITY, 'value' => '0'], 'Entry::value.liability', 'une structure non assujettie laisse la case vide');

		$this->assertAccepted(['code', 'key', 'value'], ['code' => ProvisionLib::COWS, 'key' => 'dotation', 'value' => '8000'], 'la dotation à la provision de l\'article 73 A');
		$this->assertRefused(['code', 'key', 'value'], ['code' => ProvisionLib::COWS, 'key' => 'end', 'value' => '8000'], 'Entry::key.check', 'la fin de la provision se déduit');

		$this->assertAccepted(['code', 'key', 'value'], ['code' => FixedAssetLib::DEFERRED, 'key' => '12', 'value' => '3000'], 'les amortissements différés d\'une fiche');
		$this->assertRefused(['code', 'key', 'value'], ['code' => FixedAssetLib::DEFERRED, 'key' => 'dep', 'value' => '3000'], 'Entry::key.check', 'la clé des différés est un numéro de fiche');
		$this->assertRefused(['code', 'value'], ['code' => FixedAssetLib::DEFERRED, 'value' => '3000'], 'Entry::code.check', 'les différés ne sont pas une case');
		$this->assertRefused(['code', 'label', 'value'], ['code' => FixedAssetLib::DEFERRED, 'label' => 'Tracteur', 'value' => '3000'], 'Entry::code.check', 'ni un groupe de lignes libres');
		$this->assertRefused(['code', 'key', 'value'], ['code' => FixedAssetLib::DEFERRED, 'key' => '12', 'value' => '-5'], 'Entry::value.positive', 'des différés négatifs');

		$this->assertAccepted(['code', 'key', 'text'], ['code' => FixedAssetLib::TITLE_ENTRY, 'key' => '812', 'text' => '2023-05-12'], 'I11 : la date d\'acquisition de titres cédés');
		$this->assertRefused(['code', 'key', 'text'], ['code' => FixedAssetLib::TITLE_ENTRY, 'key' => '812', 'text' => '2023-02-30'], 'Entry::text.date', 'une date qui n\'existe pas');
		$this->assertRefused(['code', 'key', 'text'], ['code' => FixedAssetLib::TITLE_ENTRY, 'key' => 'titres', 'text' => '2023-05-12'], 'Entry::key.check', 'la clé est un numéro d\'écriture');

	}

	/** Les amortissements différés d'une cession se relisent par fiche, et restent hors des cases et des lignes. */
	public function testDeferred(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$before = EntryLib::getByFinancialYear($eFinancialYear);

		foreach([3000, 3500] as $value) {

			$eEntry = new Entry([
				'financialYear' => $eFinancialYear,
				'code' => FixedAssetLib::DEFERRED,
				'key' => '12',
				'value' => $value,
			]);

			EntryLib::saveLine($eEntry, NULL);

		}

		$this->assertEquals(1, $this->countEntries($eFinancialYear, FixedAssetLib::DEFERRED), 'une seule ligne par fiche');
		$this->assertEquals([12 => 3500.0], EntryLib::getDeferred($eFinancialYear), 'la dernière saisie, par numéro de fiche');
		$this->assertEquals($before, EntryLib::getByFinancialYear($eFinancialYear), 'les différés ne sont ni une case ni une ligne');

		EntryLib::reset($eFinancialYear, FixedAssetLib::DEFERRED, '12');

		$this->assertEquals([], EntryLib::getDeferred($eFinancialYear), 'vidés, ils disparaissent');

	}

	/** I11 : la date d'acquisition de titres cédés se relit par écriture, et reste hors des cases et des lignes. */
	public function testTitleEntry(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$before = EntryLib::getByFinancialYear($eFinancialYear);

		foreach(['2023-05-12', '2023-06-01'] as $text) {
			EntryLib::saveLineText(new Entry([
				'financialYear' => $eFinancialYear,
				'code' => FixedAssetLib::TITLE_ENTRY,
				'key' => '812',
				'text' => $text,
			]));
		}

		$this->assertEquals(1, $this->countEntries($eFinancialYear, FixedAssetLib::TITLE_ENTRY), 'une seule ligne par écriture');
		$this->assertEquals([812 => '2023-06-01'], EntryLib::getTitleEntries($eFinancialYear), 'la dernière saisie, par numéro d\'écriture');
		$this->assertEquals($before, EntryLib::getByFinancialYear($eFinancialYear), 'la date n\'est ni une case ni une ligne');

		EntryLib::reset($eFinancialYear, FixedAssetLib::TITLE_ENTRY, '812');

		$this->assertEquals([], EntryLib::getTitleEntries($eFinancialYear), 'vidée, elle disparaît');

	}

	/**
	 * Incrément 4, page 1 : une case texte s'écrit dans `text` avec le texte qu'elle remplace, une case
	 * saisie dans `text` seule, une case à cocher dans `value`, et chacune se relit sous son code.
	 */
	public function testDeclarationCasesAreSaved(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$this->saveText($eFinancialYear, DeclarationLib::NAME, 'GAEC des Gardes', 'Ferme Des Gardes');
		$this->saveText($eFinancialYear, DeclarationLib::ACTIVITY, 'Maraîchage', NULL);
		$this->saveCase($eFinancialYear, DeclarationLib::DISPENSATION, 1, NULL);

		$entries = EntryLib::getByFinancialYear($eFinancialYear)['entries'];

		$this->assertEquals(['GAEC des Gardes', 'Ferme Des Gardes', NULL, NULL], [$entries[DeclarationLib::NAME]['text'], $entries[DeclarationLib::NAME]['computedText'], $entries[DeclarationLib::NAME]['value'], $entries[DeclarationLib::NAME]['computed']], 'une case texte pré-calculée garde le texte qu\'elle remplace');
		$this->assertEquals(['Maraîchage', NULL], [$entries[DeclarationLib::ACTIVITY]['text'], $entries[DeclarationLib::ACTIVITY]['computedText']], 'une case texte saisie n\'a pas de texte calculé');
		$this->assertEquals([1, NULL], [$entries[DeclarationLib::DISPENSATION]['value'], $entries[DeclarationLib::DISPENSATION]['text']], 'une case à cocher s\'écrit en 0 ou 1');

		$this->saveText($eFinancialYear, DeclarationLib::ACTIVITY, 'Maraîchage et volailles', NULL);

		$this->assertEquals(1, $this->countEntries($eFinancialYear, DeclarationLib::ACTIVITY), 'une seule ligne par case texte');

	}

	/**
	 * Une adresse pré-calculée plus longue que la colonne se borne à sa longueur : la case corrigée s'enregistre
	 * en gardant le calcul qu'elle remplace, qui ne se signale pas changé à la relecture.
	 */
	public function testLongPrecomputedText(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$address = str_repeat('12 route des Exemples, ', 13).'63000 Clermont-Ferrand';
		$this->assertEquals(TRUE, mb_strlen($address) > 300, 'une adresse de plus de 300 signes');

		$case = DeclarationLib::getPrecomputedCase(DeclarationLib::TEXT, $address, NULL);
		$this->assertEquals(255, mb_strlen($case['computed']), 'le calcul se borne à la longueur de la colonne');

		$this->saveText($eFinancialYear, Form2065_2026Lib::ADDRESS, '12 route des Exemples, 63000 Clermont-Ferrand', $case['computed']);

		$entry = EntryLib::getByFinancialYear($eFinancialYear)['entries'][Form2065_2026Lib::ADDRESS];

		$this->assertEquals($case['computed'], $entry['computedText'], 'la case corrigée garde le calcul qu\'elle remplace');
		$this->assertEquals(NULL, DeclarationLib::getPrecomputedCase(DeclarationLib::TEXT, $address, $entry)['changed'], 'et le calcul relu n\'a pas changé');

	}

	/** Incrément 4 : ce que la validation refuse sur la page 1 et sur une ligne libre sans montant, depuis que value est nullable. */
	public function testDeclarationValidation(): void {

		$this->assertRefused(['code', 'value'], ['code' => DeclarationLib::DISPENSATION, 'value' => '5'], 'Entry::value.boolean', 'une case à cocher vaut 0 ou 1');
		$this->assertRefused(['code', 'text'], ['code' => DeclarationLib::START, 'text' => '2025-13-40'], 'Entry::text.date', 'une date invalide');
		$this->assertRefused(['code', 'text'], ['code' => DeclarationLib::ACTIVITY, 'text' => str_repeat('a', 256)], 'Entry::text.check', 'un texte plus long que la colonne');
		$this->assertRefused(['code', 'label', 'value'], ['code' => 'FR', 'label' => 'Indemnités journalières', 'value' => ''], 'Entry::value.empty', 'une ligne libre sans montant');

		$this->assertAccepted(['code', 'value'], ['code' => DeclarationLib::DISPENSATION, 'value' => '0'], 'une case décochée');
		$this->assertAccepted(['code', 'text'], ['code' => DeclarationLib::START, 'text' => '2025-02-01'], 'une date valide');
		$this->assertAccepted(['code', 'text'], ['code' => DeclarationLib::ACTIVITY, 'text' => str_repeat('a', 255)], 'un texte de la longueur de la colonne');
		$this->assertRefused(['code', 'value'], ['code' => DeclarationLib::CESSATION, 'value' => '3'], 'Entry::value.choice', 'Y18 : un motif hors de la liste');
		$this->assertRefused(['code', 'value'], ['code' => DeclarationLib::CESSATION, 'value' => '0'], 'Entry::value.choice', 'Y18 : zéro n\'est pas un motif');
		$this->assertAccepted(['code', 'value'], ['code' => DeclarationLib::CESSATION, 'value' => (string)DeclarationLib::CESSATION_DEATH], 'Y18 : un motif de la liste');
		$this->assertRefused(['code', 'text'], ['code' => DeclarationLib::CESSATION_DATE, 'text' => '2025-02-30'], 'Entry::text.date', 'Y18 : une date de cessation invalide');

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$eEntry = new Entry(['financialYear' => $eFinancialYear]);
		$eEntry->build(EntryLib::getPropertiesCreate(), ['code' => 'FR', 'label' => 'Indemnités journalières', 'value' => '640']);
		EntryLib::create($eEntry);

		$fw = new \FailWatch();
		$eEntry->build(EntryLib::getPropertiesUpdate(), ['label' => 'Indemnités journalières', 'value' => '']);
		$this->assertEquals(TRUE, $fw->has('Entry::value.empty'), 'vider le montant d\'une ligne libre est refusé à la modification');

	}

	/** R72, R121, R122 : le droit d'écrire est celui d'écrire en comptabilité, et seule une liasse déposée refuse la saisie et le détail d'une case. */
	public function testRights(): void {

		$eEntry = new Entry(['isDeposited' => FALSE]);

		$this->assertEquals(TRUE, \structure\Structure::getConnected()->canManageAccounting(), 'l\'administrateur tient la comptabilité');
		$this->assertEquals(TRUE, $eEntry->canWrite(), 'et écrit donc les saisies');
		$this->assertEquals(TRUE, $eEntry->canRead(), 'qu\'il lit aussi');
		$this->assertEquals(TRUE, $eEntry->acceptWrite(), 'un brouillon accepte la saisie');
		$this->assertEquals(FALSE, new Entry(['isDeposited' => TRUE])->acceptWrite(), 'une liasse déposée la refuse');
		$this->assertEquals(TRUE, $eEntry->acceptRead(), 'un brouillon ouvre le détail de ses cases');
		$this->assertEquals(FALSE, new Entry(['isDeposited' => TRUE])->acceptRead(), 'une liasse déposée ne l\'ouvre plus');

	}

	private function getAdministrator(): \user\User {

		return \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get()['user'];

	}

	/** Bout I : une case pré-calculée saisie à la valeur de son calcul revient au calcul, sans rien garder. */
	public function testCaseEqualToComputedIsNotEntered(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$this->saveCase($eFinancialYear, 'FM', 1000, 1000);

		$this->assertEquals(0, $this->countEntries($eFinancialYear, 'FM'), 'la valeur du calcul n\'est pas une saisie');

		$this->saveCase($eFinancialYear, 'FM', 1200, 1000);
		$this->saveCase($eFinancialYear, 'FM', 1000, 1000);

		$this->assertEquals(0, $this->countEntries($eFinancialYear, 'FM'), 'ressaisir la valeur du calcul retire la saisie');

		$this->saveCase($eFinancialYear, 'FM', 1200, 1000);

		$this->assertEquals(1200, EntryLib::getByFinancialYear($eFinancialYear)['entries']['FM']['value'], 'une autre valeur reste saisie');

		$this->saveCase($eFinancialYear, 'FO', 450, 450);

		$this->assertEquals(1, $this->countEntries($eFinancialYear, 'FO'), 'une case sans calcul garde sa saisie, même égale à ce que reçoit l\'enregistrement');

	}

	/** Bout I : un texte pré-calculé saisi tel que le calcul le donne revient au calcul. */
	public function testTextEqualToComputedIsNotEntered(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$this->saveText($eFinancialYear, DeclarationLib::NAME, 'Ferme Des Gardes', 'Ferme Des Gardes');

		$this->assertEquals(0, $this->countEntries($eFinancialYear, DeclarationLib::NAME), 'le texte du calcul n\'est pas une saisie');

		$this->saveText($eFinancialYear, DeclarationLib::NAME, 'GAEC des Gardes', 'Ferme Des Gardes');
		$this->saveText($eFinancialYear, DeclarationLib::NAME, 'Ferme Des Gardes', 'Ferme Des Gardes');

		$this->assertEquals(0, $this->countEntries($eFinancialYear, DeclarationLib::NAME), 'ressaisir le texte du calcul retire la saisie');

		$this->saveText($eFinancialYear, DeclarationLib::NAME, 'GAEC des Gardes', 'Ferme Des Gardes');

		$this->assertEquals(1, $this->countEntries($eFinancialYear, DeclarationLib::NAME), 'un autre texte reste saisi');

	}

	/** Bout I : une ligne pré-calculée saisie à la valeur de son calcul revient au calcul. */
	public function testLineEqualToComputedIsNotEntered(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$saveLine = function(int $value, int $computed) use($eFinancialYear): void {

			$eEntry = new Entry(['financialYear' => $eFinancialYear]);
			$eEntry->build(['code', 'key', 'value'], ['code' => 'FP', 'key' => ResultLib::LONG_LOSS, 'value' => (string)$value]);

			EntryLib::saveLine($eEntry, $computed);

		};

		$saveLine(500, 500);

		$this->assertEquals(0, $this->countEntries($eFinancialYear, 'FP'), 'la valeur du calcul n\'est pas une saisie');

		$saveLine(800, 500);
		$saveLine(500, 500);

		$this->assertEquals(0, $this->countEntries($eFinancialYear, 'FP'), 'ressaisir la valeur du calcul retire la saisie');

		$saveLine(800, 500);

		$this->assertEquals(800, EntryLib::getByFinancialYear($eFinancialYear)['lines']['FP'][0]['value'], 'une autre valeur reste saisie');

	}

	/** Bout I : une part d'associé saisie à la valeur de son calcul revient au calcul. */
	public function testShareEqualToComputedIsNotEntered(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);
		$eAssociate = $this->createAssociate($eFinancialYear);

		$saveShare = function(int $value, int $computed) use($eFinancialYear, $eAssociate): void {

			$eEntry = new Entry(['financialYear' => $eFinancialYear]);

			$fw = new \FailWatch();
			$eEntry->build(['associate', 'code', 'value'], ['associate' => (string)$eAssociate['id'], 'code' => ShareLib::INCOME, 'value' => (string)$value]);
			$this->assertEquals(TRUE, $fw->ok(), 'la part se construit');

			EntryLib::saveShare($eEntry, $computed);

		};

		$countShares = fn() => Entry::model()
			->whereFinancialYear($eFinancialYear)
			->whereAssociate($eAssociate)
			->count();

		$saveShare(6000, 6000);

		$this->assertEquals(0, $countShares(), 'la valeur du calcul n\'est pas une saisie');

		$saveShare(7000, 6000);
		$saveShare(6000, 6000);

		$this->assertEquals(0, $countShares(), 'ressaisir la valeur du calcul retire la saisie');

		$saveShare(7000, 6000);

		$this->assertEquals(1, $countShares(), 'une autre valeur reste saisie');

	}

	/** Bout I : un calcul absent s'affiche 0, donc un 0 saisi dans ce qui est pré-calculé revient au calcul. */
	public function testZeroOnAbsentComputedIsNotEntered(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$this->saveCase($eFinancialYear, 'FM', 0, NULL);

		$this->assertEquals(0, $this->countEntries($eFinancialYear, 'FM'), 'un 0 sur une case sans calcul n\'est pas une saisie');

		$this->saveCase($eFinancialYear, 'FO', 0, NULL);

		$this->assertEquals(1, $this->countEntries($eFinancialYear, 'FO'), 'une case qui n\'est pas pré-calculée garde son 0');

		$eEntry = new Entry(['financialYear' => $eFinancialYear]);
		$eEntry->build(['code', 'key', 'value'], ['code' => 'FP', 'key' => ResultLib::LONG_LOSS, 'value' => '0']);

		EntryLib::saveLine($eEntry, NULL);

		$this->assertEquals(0, $this->countEntries($eFinancialYear, 'FP'), 'un 0 sur une ligne sans calcul n\'est pas une saisie');

		$eAssociate = $this->createAssociate($eFinancialYear);

		foreach([ShareLib::INCOME, ShareLib::CREDIT] as $code) {

			$eEntry = new Entry(['financialYear' => $eFinancialYear]);

			$fw = new \FailWatch();
			$eEntry->build(['associate', 'code', 'value'], ['associate' => (string)$eAssociate['id'], 'code' => $code, 'value' => '0']);
			$this->assertEquals(TRUE, $fw->ok(), $code.' se construit');

			EntryLib::saveShare($eEntry, NULL);

		}

		$cEntry = Entry::model()
			->select(['code'])
			->whereFinancialYear($eFinancialYear)
			->whereAssociate($eAssociate)
			->getCollection();

		$this->assertEquals([ShareLib::CREDIT], $cEntry->getColumn('code'), 'un 0 sur une part sans calcul n\'est pas une saisie, un crédit d\'impôt saisi à 0 le reste');

	}

	/** Bout I : un 0 saisi en FS ou en FT déclare un résultat nul, et reste une saisie qui vide l'autre case. */
	public function testZeroInResultPairStaysEntered(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		$this->saveCase($eFinancialYear, 'FS', 0, NULL);

		$this->assertEquals(0, EntryLib::getByFinancialYear($eFinancialYear)['entries']['FS']['value'], 'un 0 en FS reste saisi');

		$this->saveCase($eFinancialYear, 'FT', 0, NULL);

		$this->assertEquals(0, $this->countEntries($eFinancialYear, 'FS'), 'un 0 en FT vide FS');
		$this->assertEquals(1, $this->countEntries($eFinancialYear, 'FT'), 'un 0 en FT reste saisi');

		$this->saveCase($eFinancialYear, 'FS', 500, 500);

		$this->assertEquals(0, $this->countEntries($eFinancialYear, 'FS'), 'FS saisie à la valeur de son calcul revient au calcul');

	}

	private function createAssociate(\financialYear\FinancialYear $eFinancialYear): Associate {

		$eAssociate = new Associate(['financialYear' => $eFinancialYear, 'form' => TaxReturnLib::FORM_2139]);

		$fw = new \FailWatch();
		$eAssociate->build(AssociateLib::getPropertiesCreate()($eAssociate), [
			'type' => Associate::LEGAL,
			'legalCategory' => '6598',
			'legalName' => 'GFA des Prés Hauts',
			'siren' => '000000018',
			'street1' => 'Le Bourg',
			'street2' => '',
			'postcode' => '15130',
			'city' => 'Ytrac',
			'country' => '75',
			'quality' => Associate::MANAGER,
			'capitalShare' => '50',
			'shares' => '500',
			'profitShare' => '50',
			'compensation' => '',
			'interest' => '',
			'youngFarmerAllowance' => '',
		], new \PropertyList('create'));
		$this->assertEquals(TRUE, $fw->ok(), 'l\'associé se construit');

		AssociateLib::create($eAssociate);

		return $eAssociate;

	}

	private function saveCase(\financialYear\FinancialYear $eFinancialYear, string $code, int|float $value, ?int $computed): void {

		$eEntry = new Entry(['financialYear' => $eFinancialYear]);

		$property = ($code === ResultLib::WORKFORCE) ? 'workforce' : 'value';

		$fw = new \FailWatch();
		$eEntry->build(['code', $property], ['code' => $code, $property => (string)$value]);
		$this->assertEquals(TRUE, $fw->ok(), $code.' se construit');

		EntryLib::saveCase($eEntry, $computed);

	}

	private function saveText(\financialYear\FinancialYear $eFinancialYear, string $code, string $text, ?string $computedText): void {

		$eEntry = new Entry(['financialYear' => $eFinancialYear]);

		$fw = new \FailWatch();
		$eEntry->build(['code', 'text'], ['code' => $code, 'text' => $text]);
		$this->assertEquals(TRUE, $fw->ok(), $code.' se construit');

		EntryLib::saveCase($eEntry, $computedText);

	}

	private function countEntries(\financialYear\FinancialYear $eFinancialYear, string $code): int {

		return Entry::model()
			->whereFinancialYear($eFinancialYear)
			->whereCode($code)
			->count();

	}

	/**
	 * La section B d'un exercice fictif dont FM se calcule à `$compensation` et le solde des cessions à
	 * long terme vaut `$long`, avec les saisies relues.
	 */
	private function compute(array $saved, ?int $compensation, int $long = 0): array {

		return ResultLib::compute(
			['FJ' => 10000, 'EY' => 0],
			($compensation === NULL) ? [] : ['644' => $compensation],
			TRUE,
			['long' => $long, 'deferred' => 0, 'lossReintegrated' => 0, 'lossDeducted' => 0],
			FALSE,
			NULL,
			$saved['entries'],
			$saved['lines'],
			FALSE,
			TRUE,
			NULL,
			NULL,
			NULL,
			NULL
		);

	}

	/** Une surface se saisit en hectares et en ares, et s'enregistre en ares. */
	public function testArea(): void {

		$fw = new \FailWatch();

		$eEntry = new Entry();
		$eEntry->build(['code', 'value'], ['code' => 'HC', 'hectares' => '12', 'ares' => '5', 'value' => '999']);

		$this->assertEquals(TRUE, $fw->ok());
		$this->assertEquals(1205.0, (float)$eEntry['value'], 'la valeur postée est ignorée, la surface se compose des deux champs');

	}

	/**
	 * e7 : la part du résultat se saisit en valeur absolue dans la sous-colonne de son signe (R97). L'associé
	 * n'est pas posé, son refus ne touche pas la valeur, que ce test lit seule.
	 */
	public function testShareResultColumn(): void {

		$properties = ['associate', 'code', 'value'];

		$build = function(array $input) use($properties): array {

			$fw = new \FailWatch();

			$eEntry = new Entry();
			$eEntry->build($properties, $input + ['associate' => '', 'code' => ShareLib::RESULT]);

			return [$fw->has('Entry::value.column'), $eEntry['value'] ?? NULL];

		};

		$this->assertEquals([FALSE, -5000], $build(['column' => ShareLib::DEFICIT, 'value' => '5000']), 'la sous-colonne déficit rend la part négative');
		$this->assertEquals([FALSE, 5000], $build(['column' => ShareLib::PROFIT, 'value' => '5000']), 'la sous-colonne bénéfice la garde positive');
		$this->assertEquals([FALSE, 0], $build(['column' => ShareLib::DEFICIT, 'value' => '0']), 'zéro reste zéro');
		$this->assertEquals([FALSE, -5000], $build(['value' => '-5000']), 'sans sous-colonne, la part garde son signe');
		$this->assertEquals(TRUE, $build(['column' => ShareLib::DEFICIT, 'value' => '-5000'])[0], 'une valeur négative dans une sous-colonne se refuse');
		$this->assertEquals(TRUE, $build(['column' => 'total', 'value' => '5000'])[0], 'une sous-colonne inconnue se refuse');
		$this->assertRefused($properties, ['associate' => '', 'code' => ShareLib::RESULT, 'column' => ShareLib::DEFICIT, 'value' => ''], 'Entry::value.empty', 'une valeur vide en déficit se refuse comme en bénéfice, elle ne devient pas 0');
		$this->assertRefused($properties, ['associate' => '', 'code' => ShareLib::INCOME, 'column' => ShareLib::DEFICIT, 'value' => '5000'], 'Entry::value.column', 'seule la part du résultat a des sous-colonnes');

	}

	private function assertRefused(array $properties, array $input, string $fail, string $message, Entry $eEntry = new Entry()): void {

		$fw = new \FailWatch();
		$eEntry->build($properties, $input);

		$this->assertEquals(TRUE, $fw->has($fail), $message);

	}

	private function assertAccepted(array $properties, array $input, string $message, Entry $eEntry = new Entry()): void {

		$fw = new \FailWatch();
		$eEntry->build($properties, $input);

		$this->assertEquals(TRUE, $fw->ok(), $message);

	}

}
?>
