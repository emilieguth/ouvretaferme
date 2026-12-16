<?php
namespace financialYear;

/**
 * Le régime du bénéfice agricole que le formulaire de création propose à l'exercice qui suit le dernier
 * (`FinancialYearLib::proposeTaxSystem()`), d'après la moyenne des encaissements des trois années civiles qui
 * précèdent la sienne (CGI, art. 69 I).
 *
 * Le décor est celui des cartes du micro (`journal\MicroBookFixtureTest`) : F1, avec ses exercices civils de 2024 à
 * 2027, devient dans la transaction de chaque méthode une entreprise individuelle tenue en trésorerie, 2025 et 2026
 * clos, 2027 ouvert et dernier. L'exercice proposé est donc 2028, qui juge les revenus 2028 sur 2025 à 2027, sous la
 * limite de 129 200 € (`ThresholdLib::MICRO_BA_THRESHOLDS`, BOI-BAREME-000044 § 40). Les montants attendus sont
 * calculés à la main.
 *
 * Les cas qui parcourent les régimes passent par `eachRegime()` : en comptabilité, assujettie ou non, la proposition
 * suit la moyenne ; au livre des recettes, rien n'est proposé, la sortie vers le réel attendant le bilan d'entrée.
 *
 * Lancement : dev/test package=financialYear file=TaxSystemProposal
 */
class TaxSystemProposalTest extends \journal\MicroBookFixtureTest {

	const DESCRIPTION = 'Recette du décor de la proposition du régime fiscal';

	const CLASS_AGRICULTURAL = '70111';
	const CLASS_ANCILLARY = '70791';

	public function setUp(): void {

		parent::setUp();

		// 2027 n'est pas fini : la moyenne se lit « à ce jour »
		$this->setClock('2027-11-15 10:00:00');

	}

	/** 3 × 140 000 / 3 = 140 000 > 129 200 : le micro-BA passe au réel simplifié, et l'impôt sur le revenu se propose. */
	public function testMicroAboveTheThresholdGoesReal(): void {

		$this->eachProposalRegime(function(string $accountingMode, string $label) {

			$this->prepare($accountingMode, FinancialYear::MICRO_BA);
			$this->createReceipts([2025 => 140000.0, 2026 => 140000.0, 2027 => 140000.0]);

			$eFinancialYear = $this->propose();

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals(FinancialYear::MICRO_BA, $eFinancialYear['taxSystem'], $label.' : après un livre des recettes, le régime est recopié');
				$this->assertEquals(NULL, $eFinancialYear['taxSystemProposal'], $label.' : sans proposition');
				return;
			}

			$this->assertEquals(FinancialYear::BA_REEL_SIMPLIFIE, $eFinancialYear['taxSystemProposal']['taxSystem'], $label.' : le réel simplifié est proposé');
			$this->assertEquals(NULL, $eFinancialYear['taxSystem'], $label.' : sans être coché, le choix reste à faire (décidé le 2026-11-08)');
			$this->assertEquals(NULL, $eFinancialYear['incomeTax'], $label.' : ni l\'impôt, qui suit le régime');
			$this->assertEquals(FALSE, $eFinancialYear['isIncomeTaxProposed'], $label.' : proposeIncomeTax() ne propose rien sans régime');
			$this->assertEquals(140000.0, $eFinancialYear['taxSystemProposal']['threshold']['lines'][0]['amount'], $label.' : la moyenne de 2025 à 2027');
			$this->assertEquals(129200, $eFinancialYear['taxSystemProposal']['threshold']['lines'][0]['limit'], $label.' : la limite des revenus 2028');
			$this->assertEquals([2025, 2026, 2027], $eFinancialYear['taxSystemProposal']['threshold']['years'], $label.' : les trois années lues');
			$this->assertEquals(TRUE, $eFinancialYear['taxSystemProposal']['isProvisional'], $label.' : 2027 n\'est pas fini au 15/11/2027');

		});

	}

	/** La moyenne égale au seuil ne le dépasse pas (« excède », art. 69 I) : le micro-BA reste. */
	public function testMicroAtTheThresholdStays(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::MICRO_BA);
		$this->createReceipts([2025 => 129200.0, 2026 => 129200.0, 2027 => 129200.0]);

		$eFinancialYear = $this->propose();

		$this->assertEquals(FinancialYear::MICRO_BA, $eFinancialYear['taxSystem'], 'le micro-BA reste');
		$this->assertEquals(NULL, $eFinancialYear['taxSystemProposal'], 'rien ne change, rien ne se dit');

	}

	/** 3 × 100 000 / 3 = 100 000 ≤ 129 200 : une entreprise individuelle au réel revient au micro-BA, sans choix d'impôt. */
	public function testRealBelowTheThresholdReturnsToMicro(): void {

		$this->eachProposalRegime(function(string $accountingMode, string $label) {

			$this->prepare($accountingMode, FinancialYear::BA_REEL_SIMPLIFIE);
			$this->createReceipts([2025 => 100000.0, 2026 => 100000.0, 2027 => 100000.0]);

			$eFinancialYear = $this->propose();

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals(NULL, $eFinancialYear['taxSystemProposal'], $label.' : après un livre des recettes, rien n\'est proposé');
				return;
			}

			$this->assertEquals(FinancialYear::MICRO_BA, $eFinancialYear['taxSystemProposal']['taxSystem'], $label.' : le micro-BA est proposé');
			$this->assertEquals(NULL, $eFinancialYear['taxSystem'], $label.' : sans être coché');
			$this->assertEquals(NULL, $eFinancialYear['incomeTax'], $label.' : le micro ne porte pas de choix d\'impôt (incomeTax.micro)');
			$this->assertEquals(100000.0, $eFinancialYear['taxSystemProposal']['threshold']['lines'][0]['amount'], $label.' : la moyenne');

		});

	}

	/** Une SCEA créée depuis 1997 relève du réel (CGI, art. 69 D) : son régime est recopié. */
	public function testACompanyStaysReal(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::BA_REEL_SIMPLIFIE, legalCategory: 6597);
		$this->createReceipts([2025 => 100000.0, 2026 => 100000.0, 2027 => 100000.0]);

		$eFinancialYear = $this->propose();

		$this->assertEquals(FinancialYear::BA_REEL_SIMPLIFIE, $eFinancialYear['taxSystem'], 'le réel simplifié est recopié');
		$this->assertEquals(NULL, $eFinancialYear['taxSystemProposal'], 'sans proposition');

	}

	/** Une année qui manque n'y change rien : la SCEA au réel n'a rien à se voir proposer. */
	public function testACompanyWithAMissingYearStaysReal(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::BA_REEL_SIMPLIFIE, legalCategory: 6597);
		$this->createReceipts([2025 => 10000.0, 2026 => 10000.0, 2027 => 10000.0]);

		$this->updateFinancialYear($this->financialYearByYear('2025'), ['accountingType' => FinancialYear::ACCRUAL]);

		$eFinancialYear = $this->propose();

		$this->assertEquals(FinancialYear::BA_REEL_SIMPLIFIE, $eFinancialYear['taxSystem'], 'le réel simplifié est recopié');
		$this->assertEquals(NULL, $eFinancialYear['taxSystemProposal'], 'sans proposition');

	}

	/** Au-dessus du seuil, une société au micro-BA passe au réel comme un entrepreneur individuel (art. 69 I). */
	public function testACompanyAboveTheThresholdGoesReal(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::MICRO_BA, legalCategory: 6598);
		$this->createReceipts([2025 => 140000.0, 2026 => 140000.0, 2027 => 140000.0]);

		$eFinancialYear = $this->propose();

		$this->assertEquals(FinancialYear::BA_REEL_SIMPLIFIE, $eFinancialYear['taxSystemProposal']['taxSystem'], 'le réel simplifié est proposé');

	}

	/** Le réel normal sous le seuil revient lui aussi au micro-BA. */
	public function testRealNormalBelowTheThresholdReturnsToMicro(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::BA_REEL_NORMAL);
		$this->createReceipts([2025 => 100000.0, 2026 => 100000.0, 2027 => 100000.0]);

		$this->assertEquals(FinancialYear::MICRO_BA, $this->propose()['taxSystemProposal']['taxSystem'], 'le micro-BA est proposé');

	}

	/**
	 * Un GAEC de deux associés : la limite est celle d'un exploitant multipliée par deux, 2 × 129 200 = 258 400
	 * (art. 71, 1°). 250 000 de moyenne reste dessous, 260 000 la dépasse.
	 */
	public function testAGaecMultipliesTheLimit(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::BA_REEL_SIMPLIFIE, legalCategory: \structure\StructureSetting::CATEGORIE_GAEC, associates: 2);
		$this->createReceipts([2025 => 250000.0, 2026 => 250000.0, 2027 => 250000.0]);

		$eFinancialYear = $this->propose();

		$this->assertEquals(FinancialYear::MICRO_BA, $eFinancialYear['taxSystemProposal']['taxSystem'], 'sous 258 400, le GAEC revient au micro-BA');
		$this->assertEquals(258400, $eFinancialYear['taxSystemProposal']['threshold']['lines'][0]['limit'], 'la limite de deux associés');

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::MICRO_BA, legalCategory: \structure\StructureSetting::CATEGORIE_GAEC, associates: 2);
		$this->createReceipts([2025 => 260000.0, 2026 => 260000.0, 2027 => 260000.0]);

		$this->assertEquals(FinancialYear::BA_REEL_SIMPLIFIE, $this->propose()['taxSystemProposal']['taxSystem'], '780 000 / 3 = 260 000 > 258 400 : le réel simplifié');

	}

	/**
	 * Une EARL dont l'associé unique est une personne physique qui la dirige peut relever du micro-BA (CGI, art. 69 D,
	 * second alinéa). Le produit ne connaît que le nombre d'associés exploitants : la proposition est faite à une EARL
	 * qui en déclare un, à 100 000 de moyenne sous 129 200 (décidé le 2026-11-13).
	 */
	public function testAnEarlWithASingleAssociateReturnsToMicro(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::BA_REEL_SIMPLIFIE, legalCategory: \structure\StructureSetting::CATEGORIE_EARL, associates: 1);
		$this->createReceipts([2025 => 100000.0, 2026 => 100000.0, 2027 => 100000.0]);

		$eFinancialYear = $this->propose();

		$this->assertEquals(FinancialYear::MICRO_BA, $eFinancialYear['taxSystemProposal']['taxSystem'], 'le micro-BA est proposé à l\'EARL d\'un associé');
		$this->assertEquals(NULL, $eFinancialYear['taxSystem'], 'sans être coché, le choix reste à faire');
		$this->assertEquals(129200, $eFinancialYear['taxSystemProposal']['threshold']['lines'][0]['limit'], 'la limite d\'un exploitant, que 71 ne multiplie que pour un GAEC');

	}

	/**
	 * Une EARL de deux associés exploitants n'a pas d'associé unique : 69 D, premier alinéa, la soumet au réel, et son
	 * régime est recopié. Sans nombre déclaré, rien ne dit qu'elle a un associé unique, et rien n'est proposé non plus.
	 */
	public function testAnEarlWithoutASingleAssociateStaysReal(): void {

		foreach([
			[2, 'deux associés'],
			[NULL, 'sans nombre d\'associés'],
		] as [$associates, $label]) {

			$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::BA_REEL_SIMPLIFIE, legalCategory: \structure\StructureSetting::CATEGORIE_EARL, associates: $associates);
			$this->createReceipts([2025 => 100000.0, 2026 => 100000.0, 2027 => 100000.0]);

			$eFinancialYear = $this->propose();

			$this->assertEquals(FinancialYear::BA_REEL_SIMPLIFIE, $eFinancialYear['taxSystem'], 'EARL '.$label.' : le réel simplifié est recopié');
			$this->assertEquals(NULL, $eFinancialYear['taxSystemProposal'], 'EARL '.$label.' : sans proposition');

		}

	}

	/**
	 * 71 sort du premier alinéa de 69 D le GAEC dont tous les associés participent à son activité, critère que la forme
	 * totale ou partielle ne dit pas : le GAEC de deux associés revient au micro-BA sous 258 400 quelle que soit sa
	 * forme, déclarée ou non (décidé le 2026-11-13).
	 */
	public function testAGaecReturnsToMicroWhateverItsFormat(): void {

		foreach([
			[FinancialYear::TOTAL, 'total'],
			[FinancialYear::PARTIAL, 'partiel'],
			[NULL, 'sans forme'],
		] as [$gaecFormat, $label]) {

			$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::BA_REEL_SIMPLIFIE, legalCategory: \structure\StructureSetting::CATEGORIE_GAEC, associates: 2, gaecFormat: $gaecFormat);
			$this->createReceipts([2025 => 250000.0, 2026 => 250000.0, 2027 => 250000.0]);

			$eFinancialYear = $this->propose();

			$this->assertEquals(FinancialYear::MICRO_BA, $eFinancialYear['taxSystemProposal']['taxSystem'], 'GAEC '.$label.' : le micro-BA est proposé');
			$this->assertEquals(258400, $eFinancialYear['taxSystemProposal']['threshold']['lines'][0]['limit'], 'GAEC '.$label.' : la limite de deux associés (art. 71, 1°)');

		}

	}

	/**
	 * Avec une activité annexe, ses recettes rangées sortent de la moyenne (BOI-BA-CHAMP-10-40 § 200) : 100 000 de
	 * recettes agricoles et 50 000 de ventes commerciales chaque année font 100 000 de moyenne, sous le seuil.
	 */
	public function testAncillaryReceiptsLeaveTheAverage(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::BA_REEL_SIMPLIFIE);
		$this->setAncillaryActivity(TRUE);

		// À rebours : un compte créé se recopie sur les exercices suivants qui ne l'ont pas encore
		foreach(['2027', '2026', '2025'] as $year) {
			$this->createAccount(self::CLASS_ANCILLARY, $this->financialYearByYear($year), Income::COMMERCIAL_SALES);
		}

		$this->createReceipts([2025 => 100000.0, 2026 => 100000.0, 2027 => 100000.0]);

		foreach([2025, 2026, 2027] as $year) {
			$this->createOperation($this->financialYearByYear((string)$year), self::CLASS_ANCILLARY, \journal\Operation::CREDIT, 50000.0, $year.'-06-01');
		}

		$eFinancialYear = $this->propose();

		$this->assertEquals(FinancialYear::MICRO_BA, $eFinancialYear['taxSystemProposal']['taxSystem'], 'le micro-BA est proposé');
		$this->assertEquals(100000.0, $eFinancialYear['taxSystemProposal']['threshold']['lines'][0]['amount'], 'les ventes commerciales sortent de la moyenne');

	}

	/** Avec une activité annexe et aucun compte rangé, les recettes ne se séparent pas : les trois années manquent. */
	public function testUnrangedAncillaryYearsAreMissing(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::MICRO_BA);
		$this->setAncillaryActivity(TRUE);
		$this->createReceipts([2025 => 140000.0, 2026 => 140000.0, 2027 => 140000.0]);

		$eFinancialYear = $this->propose();

		$this->assertEquals(FinancialYear::MICRO_BA, $eFinancialYear['taxSystem'], 'le micro-BA est recopié');
		$this->assertEquals(NULL, $eFinancialYear['taxSystemProposal'], 'les trois années manquent, rien n\'est proposé');

	}

	/** Une année que rien ne couvre : le régime est recopié, et la phrase nomme l'année qui manque. */
	public function testAMissingYearKeepsTheCopy(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::MICRO_BA);
		$this->createReceipts([2025 => 140000.0, 2026 => 140000.0, 2027 => 140000.0]);

		// À l'engagement, 2025 ne se lit plus en encaissements (R45)
		$this->updateFinancialYear($this->financialYearByYear('2025'), ['accountingType' => FinancialYear::ACCRUAL]);

		$eFinancialYear = $this->propose();

		$this->assertEquals(FinancialYear::MICRO_BA, $eFinancialYear['taxSystem'], 'le micro-BA est recopié');
		$this->assertEquals(NULL, $eFinancialYear['taxSystemProposal'], 'sans proposition ni phrase (décidé le 2026-11-08)');

	}

	/**
	 * Un réel dont 2027 est couvert par son exercice sans aucune recette écrite : l'année se dit manquante au lieu de
	 * compter pour zéro (décidé le 2026-11-07), sinon (20 000 + 20 000 + 0) / 3 proposerait le micro-BA sur une année
	 * pas encore saisie.
	 */
	public function testACoveredYearWithoutReceiptsIsMissing(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::BA_REEL_SIMPLIFIE);
		$this->createReceipts([2025 => 20000.0, 2026 => 20000.0]);

		$eFinancialYear = $this->propose();

		$this->assertEquals(FinancialYear::BA_REEL_SIMPLIFIE, $eFinancialYear['taxSystem'], 'le réel simplifié est recopié');
		$this->assertEquals(NULL, $eFinancialYear['taxSystemProposal'], 'l\'année vide est manquante : rien n\'est proposé');

	}

	/**
	 * Une année saisie à la main compte par sa saisie, même couverte par un exercice vide (décidé le 2026-11-08) :
	 * 2027 saisie à 140 000, (140 000 + 140 000 + 140 000) / 3 = 140 000 > 129 200, le micro-BA passe au réel.
	 */
	public function testAnEnteredYearCountsByItsEntry(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::MICRO_BA);
		$this->createReceipts([2025 => 140000.0, 2026 => 140000.0]);

		// Sans build(), comme ThresholdLib l'éprouve (Article302SeptiesABis) : des montants que le panneau accepterait, et
		// `createdBy`, que `SPECIAL(user)` ne peuple pas hors session web
		\financialYear\IncomeLib::create(new \financialYear\Income([
			'year' => 2027,
			'incomeCategory' => \financialYear\Income::AGRICULTURAL,
			'amountExcludingVat' => 140000.0,
			'amountIncludingVat' => 154000.0,
			'amountTaxableIncludingVat' => NULL,
			'amountSubsidy' => 0.0,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]));

		$eFinancialYear = $this->propose();

		$this->assertEquals(FinancialYear::BA_REEL_SIMPLIFIE, $eFinancialYear['taxSystemProposal']['taxSystem'], 'le réel simplifié est proposé');
		$this->assertEquals([], $eFinancialYear['taxSystemProposal']['threshold']['missing'], 'l\'année saisie n\'est pas dite manquante');
		$this->assertEquals(140000.0, $eFinancialYear['taxSystemProposal']['threshold']['receipts'][2027], 'elle compte par sa saisie');

	}

	/**
	 * Les années d'avant le début restent à zéro, elles : créée en 2027, l'exploitation lit 2025 et 2026 pour zéro et
	 * 2027 à 30 000, (0 + 0 + 30 000) / 3 = 10 000, et revient au micro-BA.
	 */
	public function testYearsBeforeTheStartAreNotMissing(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::BA_REEL_SIMPLIFIE);
		$this->eStructure['startedAt'] = 2027;
		$this->createReceipts([2027 => 30000.0]);

		$eFinancialYear = $this->propose();

		$this->assertEquals(FinancialYear::MICRO_BA, $eFinancialYear['taxSystemProposal']['taxSystem'], 'le micro-BA est proposé');
		$this->assertEquals(10000.0, $eFinancialYear['taxSystemProposal']['threshold']['lines'][0]['amount'], 'la moyenne compte les années d\'avant pour zéro');

	}

	/**
	 * Une année qui manque ne propose rien, là même où elle pourrait changer le régime (décidé le 2026-11-08) : un
	 * entrepreneur individuel au réel garde le réel, une EARL au micro-BA garde le micro-BA.
	 */
	public function testAMissingYearProposesNothing(): void {

		foreach([
			[FinancialYear::BA_REEL_SIMPLIFIE, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, 'un entrepreneur individuel au réel'],
			[FinancialYear::MICRO_BA, 6598, 'une EARL au micro-BA'],
		] as [$taxSystem, $legalCategory, $label]) {

			$this->prepare(FinancialYear::ACCOUNTING, $taxSystem, legalCategory: $legalCategory);
			$this->createReceipts([2025 => 10000.0, 2026 => 10000.0, 2027 => 10000.0]);

			$this->updateFinancialYear($this->financialYearByYear('2025'), ['accountingType' => FinancialYear::ACCRUAL]);

			$eFinancialYear = $this->propose();

			$this->assertEquals($taxSystem, $eFinancialYear['taxSystem'], $label.' garde son régime prérempli');
			$this->assertEquals(NULL, $eFinancialYear['taxSystemProposal'], $label.' n\'a pas de proposition');

		}

	}

	/**
	 * Une exploitation créée en 2026 : 2025 compte pour zéro (BOI-BA-REG-10-10 § 20), et 2 × 200 000 / 3
	 * = 133 333,33 > 129 200. Sans la date de début, 2025 se lirait à 100 000 et la moyenne serait de 166 666,67.
	 */
	public function testYearsBeforeTheStartCountZero(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::MICRO_BA);
		$this->eStructure['startedAt'] = 2026;
		$this->createReceipts([2025 => 100000.0, 2026 => 200000.0, 2027 => 200000.0]);

		$eFinancialYear = $this->propose();

		$this->assertEquals(FinancialYear::BA_REEL_SIMPLIFIE, $eFinancialYear['taxSystemProposal']['taxSystem'], 'le réel simplifié');
		$this->assertEquals(133333.33, $eFinancialYear['taxSystemProposal']['threshold']['lines'][0]['amount'], '400 000 sur trois ans');

	}

	/** L'impôt sur les sociétés n'a pas de micro-BA : rien n'est proposé, au-dessus comme en dessous. */
	public function testCorporateTaxIsLeftAlone(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::BA_REEL_SIMPLIFIE, legalCategory: 5710);
		$this->createReceipts([2025 => 10000.0, 2026 => 10000.0, 2027 => 10000.0]);

		$eFinancialYear = $this->propose();

		$this->assertEquals(FinancialYear::BA_REEL_SIMPLIFIE, $eFinancialYear['taxSystem'], 'une SAS reste au réel');
		$this->assertEquals(NULL, $eFinancialYear['taxSystemProposal'], 'sans proposition');

	}

	/** Un exercice décalé : le micro s'applique par année civile (BOI-BA-REG-30 § 140), rien n'est proposé ni dit. */
	public function testAShiftedExerciseIsLeftAlone(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::MICRO_BA);
		$this->createReceipts([2025 => 140000.0, 2026 => 140000.0, 2027 => 140000.0]);

		$this->updateFinancialYear($this->financialYearByYear('2027'), ['endDate' => '2028-06-30']);

		$eFinancialYear = $this->propose();

		$this->assertEquals('2028-07-01', $eFinancialYear['startDate'], 'l\'exercice suivant commence au 01/07');
		$this->assertEquals(FinancialYear::MICRO_BA, $eFinancialYear['taxSystem'], 'le régime est recopié');
		$this->assertEquals(NULL, $eFinancialYear['taxSystemProposal'], 'sans phrase');

	}

	/** Un exercice recréé avant le premier : son régime a déjà été déclaré, rien n'est proposé. */
	public function testAnExerciseBeforeTheFirstIsLeftAlone(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::MICRO_BA);
		$this->createReceipts([2025 => 140000.0, 2026 => 140000.0, 2027 => 140000.0]);

		$eFinancialYearFirst = FinancialYearLib::getAll()->find(fn(FinancialYear $e) => $e['startDate'] === '2024-01-01')->first();

		$eFinancialYear = new FinancialYear([
			'startDate' => '2023-01-01',
			'endDate' => '2023-12-31',
		] + $eFinancialYearFirst->extracts(['taxSystem', 'incomeTax', 'plan', 'accountingMode', 'accountingType', 'legalCategory', 'gaecFormat', 'associates']));

		FinancialYearLib::proposeTaxSystem($this->eStructure, $eFinancialYear, $eFinancialYearFirst);

		$this->assertEquals(NULL, $eFinancialYear['taxSystemProposal'], 'le voisin n\'est pas le dernier exercice');

	}

	/**
	 * 2029 n'a pas encore de limite connue : la mesure reste incomplète sans année manquante, rien ne se dit.
	 * L'exercice 2025 passe en 2028 pour que 2026 à 2028 soient couvertes et que 2029 suive le dernier.
	 */
	public function testAYearOutsideTheScale(): void {

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::MICRO_BA);

		$eFinancialYear2028 = $this->financialYearByYear('2025');
		$this->updateFinancialYear($eFinancialYear2028, ['startDate' => '2028-01-01', 'endDate' => '2028-12-31']);

		$this->createReceipts([2026 => 140000.0, 2027 => 140000.0]);
		$this->createOperation($eFinancialYear2028, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 140000.0, '2028-06-01');

		$eFinancialYear = $this->propose();

		$this->assertEquals('2029-01-01', $eFinancialYear['startDate'], 'l\'exercice suivant est 2029');
		$this->assertEquals(FinancialYear::MICRO_BA, $eFinancialYear['taxSystem'], 'le régime est recopié');
		$this->assertEquals(NULL, $eFinancialYear['taxSystemProposal'], 'sans phrase');

	}

	/** Au 1er janvier 2028, 2027 est fini : la moyenne n'est plus « à ce jour ». */
	public function testAFinishedYearIsNotProvisional(): void {

		$this->setClock('2028-01-02 10:00:00');

		$this->prepare(FinancialYear::ACCOUNTING, FinancialYear::MICRO_BA);
		$this->createReceipts([2025 => 140000.0, 2026 => 140000.0, 2027 => 140000.0]);

		$this->assertEquals(FALSE, $this->propose()['taxSystemProposal']['isProvisional'], 'la moyenne est arrêtée');

	}

	/**
	 * L'exercice que la page de création prépare : les dates qui suivent le dernier exercice, et ce que le formulaire
	 * recopie de lui (`financialYear/page/index.p.php`, `create`).
	 */
	private function propose(): FinancialYear {

		$this->forget();

		$eFinancialYearNeighbour = FinancialYearLib::getLastFinancialYear();
		$dates = FinancialYearLib::getNextFinancialYearDates();

		$eFinancialYear = new FinancialYear([
			'startDate' => $dates['startDate'],
			'endDate' => $dates['endDate'],
		] + $eFinancialYearNeighbour->extracts(['taxSystem', 'incomeTax', 'plan', 'accountingMode', 'accountingType', 'legalCategory', 'gaecFormat', 'associates']));

		FinancialYearLib::proposeTaxSystem($this->eStructure, $eFinancialYear, $eFinancialYearNeighbour);
		FinancialYearLib::proposeIncomeTax($eFinancialYear);

		return $eFinancialYear;

	}

	/**
	 * 2025 et 2026 clos, 2027 ouvert, tous tenus en trésorerie sous le régime et la forme juridique du cas, sans
	 * activité annexe. Sans build() : `updateFinancialYear()` le dit.
	 */
	private function prepare(string $accountingMode, string $taxSystem, int $legalCategory = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, ?int $associates = NULL, ?string $gaecFormat = NULL): void {

		\journal\Operation::model()->whereDescription(self::DESCRIPTION)->delete();

		$this->eStructure['startedAt'] = 2010;
		$this->setAncillaryActivity(FALSE);

		foreach(['2025', '2026', '2027'] as $year) {

			$eFinancialYear = $this->financialYearByYear($year);

			$this->updateFinancialYear($eFinancialYear, [
				'accountingMode' => $accountingMode,
				'accountingType' => FinancialYear::CASH,
				'taxSystem' => $taxSystem,
				'incomeTax' => ($taxSystem === FinancialYear::MICRO_BA) ? NULL : (FinancialYear::INCOME_TAX_BY_LEGAL_CATEGORY[$legalCategory] ?? NULL),
				'legalCategory' => $legalCategory,
				'associates' => $associates,
				'gaecFormat' => $gaecFormat,
				'status' => ($year === '2027') ? FinancialYear::OPEN : FinancialYear::CLOSE,
				'closeDate' => ($year === '2027') ? NULL : $eFinancialYear['endDate'],
			]);

		}

	}

	private function createReceipts(array $receipts): void {

		foreach($receipts as $year => $amount) {
			$this->createOperation($this->financialYearByYear((string)$year), self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, $amount, $year.'-06-01');
		}

	}

	/** Les quatre régimes, en comptabilité et au livre des recettes, assujettis ou non. */
	private function eachProposalRegime(\Closure $scenario): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($scenario) {

			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => $hasVat]);

			$scenario($accountingMode, $accountingMode.($hasVat ? ', assujettie' : ', non assujettie'));

		});

	}

}
?>
