<?php
namespace proof;

/**
 * L'indice de confiance d'une proposition de justificatif suit les critères et la règle du
 * rapprochement bancaire (`preaccounting\SuggestionLib::computeConfidence()`, lot V2, bout 3) : le
 * montant au reste de la cible, la date de sept jours avant à quinze jours après la pièce (R-V2a-7), le
 * tiers, reconnu aussi par le nom lu dans le libellé, et la référence, plus un point pour une date à un
 * jour près et un plancher de 4 pour le montant et un numéro distinctif
 * (`SuggestionLib::computeConfidence()`). Une opération bancaire se date par l'achat que son libellé
 * écrit, quand il en écrit un (R-V2a-8).
 *
 * Les éléments sont composés à la main : l'indice se calcule sur ce que la liste a déjà chargé. La
 * structure connectée l'est aussi, pour les mots de son nom que la lecture du nom écarte.
 *
 * Lancement : dev/test package=proof file=ProposalConfidence
 */
class ProposalConfidenceTest extends \Test {

	const AMOUNT = 84.20;
	const NUMBER = 'FA-2026-0118';
	const THIRD_PARTY = 11;
	const STRUCTURE = \structure\FixtureLib::F2;
	/** Le nom et la raison sociale de la structure, que la lecture du nom écarte. */
	const STRUCTURE_NAME = 'GAEC Les Jardins de Quenouille Quenouille Fleurie';

	public function setUp(): void {

		parent::setUp();

		// Les mots de la structure se lisent en base une fois par structure : ceux d'une structure du décor se posent ici, sans lecture
		\structure\Structure::setConnected(new \structure\Structure(['id' => self::STRUCTURE]));
		self::getStructureWords()->setValue(NULL, [self::STRUCTURE => \thirdParty\ThirdPartyLib::getNameWords(self::STRUCTURE_NAME)]);

	}

	public function tearDown(): void {

		self::getStructureWords()->setValue(NULL, []);
		\structure\Structure::resetConnected();

		parent::tearDown();

	}

	public function testABankOperationCountsAmountDateThirdPartyAndReference(): void {

		$eProof = $this->getProof();

		$this->assertEquals(3, $this->getConfidence($eProof, $this->getCashflow('2026-10-03')), 'montant, date et tiers');
		$this->assertEquals(3, $this->getConfidence($eProof, $this->getCashflow('2026-10-17')), 'seize jours plus tard, au tiers suggéré du justificatif, la date compte encore dans la fenêtre du tiers');
		$this->assertEquals(1, $this->getConfidence($eProof, $this->getCashflow('2026-10-17', eThirdParty: new \thirdParty\ThirdParty())), 'sans tiers suggéré, seize jours plus tard, la date ne compte plus');
		$this->assertEquals(4, $this->getConfidence($eProof, $this->getCashflow('2026-10-03', memo: 'PRLV '.self::NUMBER)), 'la référence dans le libellé ajoute son point');
		$this->assertEquals(4, $this->getConfidence($eProof, $this->getCashflow('2026-10-03', eThirdParty: new \thirdParty\ThirdParty(), memo: 'PRLV '.self::NUMBER)), 'sans tiers, le montant et la référence valent 4');

	}

	public function testADateWithinADayCountsTwice(): void {

		$eProof = $this->getProof();

		// Le montant donne 1 dans tous les cas, l'écart rend le point de la date. L'opération n'a pas de tiers
		// suggéré : celui du justificatif ouvrirait sa fenêtre, où la date compte à trente jours
		foreach([
			['2026-10-01', 2, 'le même jour'],
			['2026-09-30', 2, 'la veille'],
			['2026-10-02', 2, 'le lendemain'],
			['2026-10-03', 1, 'deux jours plus tard'],
			['2026-10-08', 1, 'sept jours plus tard'],
			['2026-10-09', 1, 'huit jours plus tard, une facture se payant après sa date'],
			['2026-10-16', 1, 'quinze jours plus tard, la borne'],
			['2026-10-17', 0, 'seize jours plus tard'],
			['2026-09-24', 1, 'sept jours avant'],
			['2026-09-23', 0, 'huit jours avant : avant la pièce, la borne reste à sept jours'],
			['2026-10-31', 0, 'trente jours plus tard, que le rapprochement bancaire compterait encore'],
		] as [$date, $points, $label]) {
			$this->assertEquals(1 + $points, $this->getConfidence($eProof, $this->getCashflow($date, eThirdParty: new \thirdParty\ThirdParty())), $label);
		}

		$this->assertEquals(3, $this->getConfidence($eProof, $this->getCashflow('2026-09-23')), 'huit jours avant, au tiers suggéré du justificatif : la fenêtre du tiers compte la date');
		$this->assertEquals(1, $this->getConfidence($eProof, $this->getCashflow('2026-09-23', amount: -self::AMOUNT - 0.01)), 'pas à un centime, où seul le tiers compte');

		// Le passage à l'heure d'été du 29/03 fait deux jours de 47 heures, qu'une troncature compterait pour un
		$eProof['date'] = '2026-03-28';

		$this->assertEquals(3, $this->getConfidence($eProof, $this->getCashflow('2026-03-30')), 'deux jours qui passent le changement d\'heure restent deux jours');

	}

	public function testTheDueDateCountsWhenItIsCloser(): void {

		$eProof = $this->getProof();
		$eProof['date'] = '2026-09-01';
		$eProof['dueDate'] = '2026-09-30';

		$eSuggestion = $this->getCashflow('2026-09-30');

		// Le montant et le tiers donnent 2, l'échéance du jour rend les deux points de la date (R-13e)
		foreach([Proof::INVOICE, Proof::CREDIT_NOTE, NULL] as $nature) {
			$eProof['nature'] = $nature;
			$this->assertEquals(4, $this->getConfidence($eProof, $eSuggestion), 'payée le jour de son échéance, nature '.($nature ?? 'inconnue'));
		}

		$eProof['nature'] = Proof::RECEIPT;
		$this->assertEquals(2, $this->getConfidence($eProof, $eSuggestion), 'un ticket ignore l\'échéance');

		$eProof['nature'] = Proof::INVOICE;
		$this->assertEquals(4, $this->getConfidence($eProof, $this->getCashflow('2026-09-01')), 'la date de la pièce compte toujours');

		// Sans tiers suggéré, les témoins qui suivent tombent hors de la fenêtre du tiers, où la date compte à trente jours
		$eProof['dueDate'] = NULL;
		$this->assertEquals(1, $this->getConfidence($eProof, $this->getCashflow('2026-09-30', eThirdParty: new \thirdParty\ThirdParty())), 'témoin : sans échéance, vingt-neuf jours ne comptent pas');

		$eProof['dueDate'] = '2026-09-30';
		$this->assertEquals(1, $this->getConfidence($eProof, $this->getCashflow('2026-10-08', eThirdParty: new \thirdParty\ThirdParty())), 'huit jours après l\'échéance, la date ne compte pas : seule la pièce a ses quinze jours');

		// Une échéance hors de [date, date + 90 jours] est tenue pour mal lue (R-13f)
		foreach([
			['2026-11-30', '2026-11-30', 4, 'quatre-vingt-dix jours après, la borne'],
			['2026-12-01', '2026-12-01', 2, 'quatre-vingt-onze jours après'],
			['2026-08-20', '2026-08-20', 2, 'avant la date du justificatif'],
			['2027-09-01', '2027-09-01', 2, 'un an plus tard, une année mal lue'],
		] as [$dueDate, $date, $confidence, $label]) {
			$eProof['dueDate'] = $dueDate;
			$this->assertEquals($confidence - 1, $this->getConfidence($eProof, $this->getCashflow($date, eThirdParty: new \thirdParty\ThirdParty())), 'échéance '.$label);
		}

		$eProof['dueDate'] = '2026-12-30';
		$this->assertEquals(1, $this->getConfidence($eProof, $this->getCashflow('2026-12-30', eThirdParty: new \thirdParty\ThirdParty())), 'contrôle du décor : lue cent vingt jours après, l\'échéance ne compte pas');

		$eProof['edited']->value(Proof::DUE_DATE, TRUE);
		$this->assertEquals(3, $this->getConfidence($eProof, $this->getCashflow('2026-12-30', eThirdParty: new \thirdParty\ThirdParty())), 'saisie à la main, la même échéance compte');

		$eProof['dueDate'] = '2026-08-20';
		$this->assertEquals(1, $this->getConfidence($eProof, $this->getCashflow('2026-08-20', eThirdParty: new \thirdParty\ThirdParty())), 'saisie à la main, une échéance antérieure à la date reste ignorée');

	}

	public function testAllCriteriaGiveFiveAtMost(): void {

		$this->assertEquals(5, $this->getConfidence($this->getProof(), $this->getCashflow('2026-10-01', memo: 'PRLV '.self::NUMBER)), 'montant, tiers, référence et date du jour');

	}

	public function testTheCriteriaCarryTheBitsTheProposalShows(): void {

		$criteria = SuggestionLib::getCriteria($this->getProof(), $this->getCashflow('2026-10-03'));

		$this->assertEquals(\preaccounting\Suggestion::AMOUNT | \preaccounting\Suggestion::THIRD_PARTY | \preaccounting\Suggestion::DATE, $criteria['reason']->get(), 'montant, tiers et date, sans référence');

		$criteria = SuggestionLib::getCriteria($this->getProof(), new Suggestion(['source' => Suggestion::OPERATION, 'eOperation' => new \journal\Operation()]));

		$this->assertEquals(0, $criteria['reason']->get(), 'un groupe supprimé rend un ensemble vide, que l\'écran lit sans garde');

	}

	public function testThePartlyCoveredOperationComparesItsRest(): void {

		$eProof = $this->getProof();

		$this->assertEquals(3, $this->getConfidence($eProof, $this->getCashflow('2026-10-03', amount: -200.0, uncovered: self::AMOUNT)), 'le reste de l\'opération couvre le justificatif : le montant compte');
		$this->assertEquals(2, $this->getConfidence($eProof, $this->getCashflow('2026-10-03', amount: -200.0)), 'témoin : comparée à son montant, l\'opération ne le couvre pas');

	}

	public function testACashLineCountsTheNameItWrites(): void {

		$eProof = $this->getProof();
		$eProof['number'] = 'FA';

		$eCash = new \cash\Cash([
			'date' => '2026-10-03',
			'amountIncludingVat' => self::AMOUNT,
			'uncovered' => NULL,
			'description' => 'Facture FA',
		]);

		$this->assertEquals(3, $this->getConfidence($eProof, new Suggestion(['source' => Suggestion::CASH, 'cash' => $eCash])), 'montant, date et référence, et pas le tiers du justificatif, qu\'une ligne de caisse ne porte pas');

		$eProof['thirdPartyName'] = 'Frais Stripe';
		$eCash['description'] = 'Frais Stripe';

		$this->assertEquals(3, $this->getConfidence($eProof, new Suggestion(['source' => Suggestion::CASH, 'cash' => $eCash])), 'montant, date et le nom que la description écrit');

	}

	public function testTheNameReadInTheLabelCountsTheThirdParty(): void {

		$eProof = $this->getProof();
		$eProof['thirdParty'] = new \thirdParty\ThirdParty();
		$eProof['number'] = NULL;

		foreach([
			['Enza Zaden France commercial S.A.S.', 'VIR INST VERS ENZA ZADEN FRANCE', TRUE, 'les mots du nom, sans la forme juridique ni les mots communs'],
			['Enza Zaden France commercial S.A.S.', 'VIR INST VERS ENZA', TRUE, 'la moitié des mots du nom'],
			['Graines Voltz Bejo Semences', 'VIR INST VERS VOLTZ', FALSE, 'un mot sur quatre ne suffit pas'],
			['Coopérative agricole du Val', 'CREDIT AGRICOLE DU CENTRE', FALSE, 'un mot commun ne désigne personne'],
			['Bejo', 'VIR BEJOGRAINES', FALSE, 'un mot se lit en entier'],
			['Agro Service 2000', 'VIR INST VERS CAMILLE ET DOMINIQUE AGRO SERVICE 0000001', TRUE, 'un nom d\'un mot, ici « agro »'],
			['Jardins de Quenouille', 'VIR GAEC LES JARDINS DE QUENOUILLE', FALSE, 'le nom de la structure, lu à la place du vendeur, ne compte pas'],
			['Quenouille Fleurie', 'VIR QUENOUILLE FLEURIE', FALSE, 'pas plus que sa raison sociale, ici « Quenouille Fleurie »'],
			['Quenouille Bricolage', 'CB BRICOLAGE QUENOUILLE', TRUE, 'les autres mots du nom se lisent toujours'],
			['Garage Martin', 'CB GARAGE ROSSI', FALSE, 'un mot générique commun ne suffit pas, comme au classement des tiers d\'un cabinet'],
			['Boucherie Martin', 'CB BOUCHERIE DUPONT', FALSE, 'un métier non plus'],
			['Garage Martin', 'CB GARAGE MARTIN', TRUE, 'le mot qui désigne le garage se lit'],
			['Victor Martin', 'VIR VICTOR DUPONT', TRUE, 'un prénom porte la moitié d\'un nom de deux mots : admis, le point s\'ajoute sans écarter aucun candidat'],
			['SEMIVA', 'Paiement par carte x0000 stripe-semyva graine 03/04', TRUE, 'un mot de six lettres se lit à une lettre changée près'],
			['DUVAL CARBURANT', 'CARTE 20/02/26 DAC ZETA CARBURAN CB*0000', TRUE, 'ou à une lettre retirée, quand la carte tronque le nom'],
			['Motoculture Rhône', 'CB MOTOCULTURES', TRUE, 'ou à une lettre ajoutée'],
			['ATYPIC', 'CB ATIPYC', FALSE, 'pas à deux lettres près'],
			['Pause gourmande', 'VIR INST DE MARIE-PAULE', FALSE, 'un mot de cinq lettres se lit tel quel : « pause » n\'est pas « paule »'],
			['INTERMARCHE CONTACT', 'Paiement par carte x0000 carrefour contac bourg 21/07', FALSE, 'un mot d\'enseigne ne désigne personne, à une lettre près ou non'],
		] as [$name, $memo, $expected, $message]) {

			$eProof['thirdPartyName'] = $name;

			$criteria = SuggestionLib::getCriteria($eProof, $this->getCashflow('2026-10-03', eThirdParty: new \thirdParty\ThirdParty(), memo: $memo));

			$this->assertEquals($expected, $criteria['reason']->value(\preaccounting\Suggestion::THIRD_PARTY), $message);

		}

		$eProof['thirdPartyName'] = 'Enza Zaden';

		$eSuggestion = $this->getCashflow('2026-10-03', eThirdParty: new \thirdParty\ThirdParty(), memo: 'PAIEMENT PAR CARTE');
		$eSuggestion['cashflow']['name'] = 'VIR ENZA ZADEN';

		$this->assertTrue(SuggestionLib::getCriteria($eProof, $eSuggestion)['reason']->value(\preaccounting\Suggestion::THIRD_PARTY), 'le nom de l\'opération se lit aussi quand le memo est rempli');

		$eProof['thirdPartyName'] = NULL;

		$this->assertFalse(SuggestionLib::getCriteria($eProof, $eSuggestion)['reason']->value(\preaccounting\Suggestion::THIRD_PARTY), 'sans nom lu, rien à lire');

	}

	public function testTheAmountAndADistinctNumberGiveFour(): void {

		$eProof = $this->getProof();
		$eProof['thirdParty'] = new \thirdParty\ThirdParty();

		foreach([
			['4162432', 'VIR FAC 4162432', 4, 'un numéro de sept chiffres'],
			['FA-2026-0118', 'PRLV FA-2026-0118', 4, 'un numéro de lettres et de chiffres'],
			['12', 'VIR 12 SACS', 2, 'un numéro de deux chiffres se trouve par hasard'],
			['FACT', 'VIR FACT', 2, 'un numéro sans chiffre aussi'],
			['2603', 'VIR FAC 2603 OCT', 4, 'un numéro de quatre chiffres qu\'aucun chiffre ne prolonge'],
			['2603', 'VIR FA-2603/OCT', 4, 'le même, borné par des séparateurs'],
			['2603', 'VIR 12603271', 2, 'le même, au milieu d\'un nombre plus long : la référence compte, pas le plancher'],
		] as [$number, $memo, $expected, $message]) {

			$eProof['number'] = $number;

			// Seize jours après : ni la date ni le tiers ne comptent, montant et référence donnent 2
			$this->assertEquals($expected, $this->getConfidence($eProof, $this->getCashflow('2026-10-17', eThirdParty: new \thirdParty\ThirdParty(), memo: $memo)), $message);

		}

		$eProof['number'] = '4162432';

		$this->assertEquals(4, $this->getConfidence($eProof, $this->getCashflow('2026-10-01', eThirdParty: new \thirdParty\ThirdParty(), memo: 'VIR FAC 4162432')), 'le plancher ne s\'ajoute pas au point double : montant, référence et date du jour donnent 4');
		$this->assertEquals(1, $this->getConfidence($eProof, $this->getCashflow('2026-10-17', amount: -12.0, eThirdParty: new \thirdParty\ThirdParty(), memo: 'VIR FAC 4162432')), 'sans le montant, la référence seule ne donne pas le plancher');

	}

	/**
	 * Une banque découpe la référence et n'en garde que les chiffres : l'année suivie du numéro compte
	 * comme la référence entière. Le plancher de 4, lui, demande le numéro tel qu'il est écrit sur la pièce.
	 */
	public function testTheReferenceSplitByTheBankCounts(): void {

		$eProof = $this->getProof();
		$eProof['thirdParty'] = new \thirdParty\ThirdParty();
		$eProof['number'] = 'FA-2026-421';

		$criteria = SuggestionLib::getCriteria($eProof, $this->getCashflow('2026-10-17', eThirdParty: new \thirdParty\ThirdParty(), memo: 'Virement en votre faveur vir inst de m anatole vernier ou Vernier 2026 421'));

		$this->assertTrue($criteria['reason']->value(\preaccounting\Suggestion::REFERENCE), 'l\'année et le numéro se suivent dans le libellé');
		$this->assertFalse($criteria['referenceDistinct'], 'le numéro n\'est pas écrit tel quel : pas de plancher');
		$this->assertEquals(2, SuggestionLib::computeConfidence($criteria), 'montant et référence');

		$criteria = SuggestionLib::getCriteria($eProof, $this->getCashflow('2026-10-17', eThirdParty: new \thirdParty\ThirdParty(), memo: 'Virement en votre faveur Vernier 421'));

		$this->assertFalse($criteria['reason']->value(\preaccounting\Suggestion::REFERENCE), 'témoin : le numéro seul, sans son année, ne compte pas');

	}

	public function testAGroupOfEntriesCountsItsThirdParty(): void {

		$eOperation = new \journal\Operation([
			'date' => '2026-10-03',
			'description' => 'Achat fournisseur',
			'amount' => self::AMOUNT,
			'thirdPartyId' => self::THIRD_PARTY,
		]);

		$this->assertEquals(3, $this->getConfidence($this->getProof(), new Suggestion(['source' => Suggestion::OPERATION, 'eOperation' => $eOperation])), 'montant, date et tiers des écritures');
		$this->assertEquals(0, $this->getConfidence($this->getProof(), new Suggestion(['source' => Suggestion::OPERATION, 'eOperation' => new \journal\Operation()])), 'un groupe supprimé depuis sa proposition ne compte rien');

	}

	public function testTheSurestProposalComesFirst(): void {

		$eProof = $this->getProof();

		$eSuggestionLate = $this->getCashflow('2026-10-20');
		$eSuggestionLate['id'] = 1;

		$eSuggestionClose = $this->getCashflow('2026-10-03');
		$eSuggestionClose['id'] = 2;

		$eSuggestionLess = $this->getCashflow('2026-09-20');
		$eSuggestionLess['id'] = 3;

		$eSuggestionLessAgain = $this->getCashflow('2026-09-20');
		$eSuggestionLessAgain['id'] = 4;

		$eProof['cSuggestion'] = new \Collection([1 => $eSuggestionLate, 2 => $eSuggestionClose, 3 => $eSuggestionLess, 4 => $eSuggestionLessAgain]);

		SuggestionLib::fillConfidence($eProof);

		$this->assertEquals([2, 3, 4, 1], array_keys($eProof['cSuggestion']->getArrayCopy()), 'l\'indice 3 en tête, puis les indices 2 du plus proche au plus loin en date, et à écart égal dans l\'ordre de leur proposition');

	}

	public function testTheBankLabelDatesThePurchase(): void {

		$eProof = $this->getProof();

		$criteria = SuggestionLib::getCriteria($eProof, $this->getCashflow('2026-10-06', memo: 'CB SUPER U 01/10'));

		$this->assertEquals('2026-10-01', $criteria['datePurchase'], 'le libellé date l\'achat');
		$this->assertEquals(0, $criteria['days'], 'et c\'est l\'achat qui se compare au justificatif');
		$this->assertEquals(4, SuggestionLib::computeConfidence($criteria), 'montant, tiers et date du jour, au lieu d\'une date à cinq jours');

		$eCash = new \cash\Cash([
			'date' => '2026-10-06',
			'amountIncludingVat' => self::AMOUNT,
			'uncovered' => NULL,
			'description' => 'Achat du 01/10',
		]);

		$this->assertEquals(NULL, SuggestionLib::getCriteria($eProof, new Suggestion(['source' => Suggestion::CASH, 'cash' => $eCash]))['datePurchase'], 'une ligne de caisse se date par elle-même');

	}

	public function testThePurchaseDateIsTheClosestValidOneInTheTenDaysBefore(): void {

		foreach([
			['CB SUPER U 28/09', '2026-10-01', '2026-09-28', 'trois jours avant'],
			['CB SUPER U 21/09', '2026-10-01', '2026-09-21', 'dix jours avant, la borne'],
			['CB SUPER U 20/09', '2026-10-01', NULL, 'onze jours avant'],
			['CB SUPER U 02/10', '2026-10-01', NULL, 'après l\'opération'],
			['CB 30/12 CARREFOUR', '2027-01-02', '2026-12-30', 'un achat de décembre débité en janvier'],
			['CB SUPER U 28/09/26', '2026-10-01', '2026-09-28', 'l\'année écrite ne compte pas'],
			['REF 31/02 CB 27/02', '2026-03-03', '2026-02-27', 'le 31/02 n\'existe pas, le suivant est retenu'],
			['REF 01/01 CB 27/09', '2026-10-01', '2026-09-27', 'le 01/01 est trop ancien, le suivant est retenu'],
			['CB 25/09 RETRAIT 28/09', '2026-10-01', '2026-09-28', 'de deux dates valides, la plus proche de l\'opération'],
			['FACTURE 2026/09/28', '2026-10-01', NULL, 'une date écrite à l\'envers ne se lit pas'],
			['PRLV FOURNISSEUR', '2026-10-01', NULL, 'pas de date'],
		] as [$label, $date, $expected, $message]) {
			$this->assertEquals($expected, SuggestionLib::getPurchaseDate([$label], $date), $message);
		}

		$this->assertEquals('2026-09-28', SuggestionLib::getPurchaseDate(['PAIEMENT PAR CARTE', 'CB SUPER U 28/09'], '2026-10-01'), 'le nom date l\'achat quand le memo, rempli, n\'en écrit pas');
		$this->assertEquals('2026-09-29', SuggestionLib::getPurchaseDate(['CB 26/09', 'SUPER U 29/09'], '2026-10-01'), 'du memo et du nom, la date la plus proche de l\'opération');
		$this->assertEquals('2026-09-28', SuggestionLib::getPurchaseDate([NULL, 'CB SUPER U 28/09'], '2026-10-01'), 'un memo absent ne gêne pas');

	}

	public function testTheBankNameDatesThePurchaseWhenTheMemoIsFilled(): void {

		$eSuggestion = $this->getCashflow('2026-10-06', memo: 'PAIEMENT PAR CARTE');
		$eSuggestion['cashflow']['name'] = 'CB SUPER U 01/10';

		$this->assertEquals('2026-10-01', SuggestionLib::getCriteria($this->getProof(), $eSuggestion)['datePurchase'], 'le memo rempli sans date ne cache pas la date du nom');

	}

	/**
	 * Le mode de règlement lu sur la pièce compte un point quand l'opération a le même moyen, lu comme au
	 * rapprochement bancaire (`preaccounting\SuggestionLib::getMethodFqnByCashflow()`), ou quand la ligne de
	 * caisse vient d'un cahier de ce moyen. Une carte se paie aussi par Stripe ou SumUp.
	 */
	public function testThePaymentMethodCounts(): void {

		$eProof = $this->getProof();

		$this->assertEquals(4, $this->getConfidence($eProof, $this->getCashflow('2026-10-01', method: \payment\MethodLib::TRANSFER)), 'contrôle : montant, tiers et date du jour, sans mode lu');

		$eProof['paymentMethod'] = Proof::TRANSFER;

		$criteria = SuggestionLib::getCriteria($eProof, $this->getCashflow('2026-10-01', method: \payment\MethodLib::TRANSFER));

		$this->assertTrue($criteria['reason']->value(\preaccounting\Suggestion::PAYMENT_METHOD), 'un virement lu et une opération de virement');
		$this->assertEquals(5, SuggestionLib::computeConfidence($criteria), 'un point de plus');

		$this->assertFalse(SuggestionLib::getCriteria($eProof, $this->getCashflow('2026-10-01', method: \payment\MethodLib::CARD))['reason']->value(\preaccounting\Suggestion::PAYMENT_METHOD), 'un virement lu et une opération par carte');

		$eProof['paymentMethod'] = Proof::CARD;

		foreach([\payment\MethodLib::CARD, \payment\MethodLib::ONLINE_CARD, \payment\MethodLib::SUMUP_CARD] as $fqn) {
			$this->assertTrue(SuggestionLib::getCriteria($eProof, $this->getCashflow('2026-10-01', method: $fqn))['reason']->value(\preaccounting\Suggestion::PAYMENT_METHOD), 'une carte lue et une opération '.$fqn);
		}

		$eProof['paymentMethod'] = Proof::BILL_EXCHANGE;

		$this->assertTrue(SuggestionLib::getCriteria($eProof, $this->getCashflow('2026-10-01', method: \payment\MethodLib::BILL_EXCHANGE))['reason']->value(\preaccounting\Suggestion::PAYMENT_METHOD), 'un effet de commerce lu et une opération d\'effet');

		$eProof['paymentMethod'] = Proof::CASH;

		$this->assertTrue(SuggestionLib::getCriteria($eProof, $this->getCash(\payment\MethodLib::CASH))['reason']->value(\preaccounting\Suggestion::PAYMENT_METHOD), 'des espèces lues et une ligne d\'un cahier d\'espèces');

		$eProof['paymentMethod'] = Proof::TRANSFER;

		$this->assertFalse(SuggestionLib::getCriteria($eProof, $this->getCash(\payment\MethodLib::CASH))['reason']->value(\preaccounting\Suggestion::PAYMENT_METHOD), 'un virement lu et une ligne d\'un cahier d\'espèces');

		$eOperation = new \journal\Operation(['date' => '2026-10-01', 'description' => 'Virement fournisseur', 'amount' => self::AMOUNT, 'thirdPartyId' => NULL]);

		$this->assertFalse(SuggestionLib::getCriteria($eProof, new Suggestion(['source' => Suggestion::OPERATION, 'eOperation' => $eOperation]))['reason']->value(\preaccounting\Suggestion::PAYMENT_METHOD), 'un groupe d\'écritures n\'a pas de moyen');

	}

	/** Sans moyen posé à l'import, l'opération se lit par son libellé, comme au rapprochement bancaire. */
	public function testThePaymentMethodIsReadInTheLabel(): void {

		$cMethod = \payment\MethodLib::deferred(\structure\Structure::getConnected());

		if($this->assertDecorPresent($cMethod->find(fn(\payment\Method $eMethod) => $eMethod['fqn'] === \payment\MethodLib::TRANSFER)->notEmpty(), 'la structure du décor a le moyen virement') === FALSE) {
			return;
		}

		$eProof = $this->getProof();
		$eProof['paymentMethod'] = Proof::TRANSFER;

		$this->assertTrue(SuggestionLib::getCriteria($eProof, $this->getCashflow('2026-10-01', memo: 'VIR SEPA FOURNISSEUR'))['reason']->value(\preaccounting\Suggestion::PAYMENT_METHOD), 'un libellé de virement');
		$this->assertFalse(SuggestionLib::getCriteria($eProof, $this->getCashflow('2026-10-01', memo: 'PRLV FOURNISSEUR'))['reason']->value(\preaccounting\Suggestion::PAYMENT_METHOD), 'un libellé de prélèvement');

	}

	/** Le point du mode et celui de la date proche s'ajoutent aux cinq critères du rapprochement : l'indice reste borné à 5. */
	public function testTheConfidenceStopsAtFive(): void {

		$eProof = $this->getProof();
		$eProof['paymentMethod'] = Proof::TRANSFER;

		$criteria = SuggestionLib::getCriteria($eProof, $this->getCashflow('2026-10-01', memo: 'VIR '.self::NUMBER, method: \payment\MethodLib::TRANSFER));

		$this->assertEquals(5, \preaccounting\SuggestionLib::computeConfidence($criteria['reason'], $criteria['amount'], $criteria['compared']), 'contrôle : les cinq critères du rapprochement');
		$this->assertTrue($criteria['dateClose'], 'contrôle : et la date du jour');
		$this->assertEquals(5, SuggestionLib::computeConfidence($criteria), 'borné à 5');

	}

	private function getCash(string $fqn): Suggestion {

		$eCash = new \cash\Cash([
			'date' => '2026-10-01',
			'amountIncludingVat' => self::AMOUNT,
			'uncovered' => NULL,
			'description' => 'Achat au comptoir',
			'register' => new \cash\Register(['paymentMethod' => new \payment\Method(['fqn' => $fqn])]),
		]);

		return new Suggestion(['source' => Suggestion::CASH, 'cash' => $eCash]);

	}

	private static function getStructureWords(): \ReflectionProperty {

		return new \ReflectionProperty(SuggestionLib::class, 'wordsByStructure');

	}

	private function getConfidence(Proof $eProof, Suggestion $eSuggestion): int {

		$criteria = SuggestionLib::getCriteria($eProof, $eSuggestion);

		return SuggestionLib::computeConfidence($criteria);

	}

	private function getProof(): Proof {

		return new Proof([
			'reading' => Proof::READ,
			'edited' => new \Set(),
			'direction' => Proof::IN,
			'nature' => NULL,
			'amount' => self::AMOUNT,
			'amountDueForPayment' => NULL,
			'installments' => NULL,
			'date' => '2026-10-01',
			'dueDate' => NULL,
			'number' => self::NUMBER,
			'thirdParty' => new \thirdParty\ThirdParty(['id' => self::THIRD_PARTY]),
			'thirdPartyName' => NULL,
			'paymentMethod' => NULL,
		]);

	}

	/** `$method` est le moyen posé à l'import (`suggestedMethod`), le libellé ne se lisant que sans lui. */
	private function getCashflow(string $date, float $amount = -self::AMOUNT, ?float $uncovered = NULL, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty(['id' => self::THIRD_PARTY]), string $memo = 'PRLV FOURNISSEUR', ?string $method = NULL): Suggestion {

		$eCashflow = new \bank\Cashflow([
			'date' => $date,
			'amount' => $amount,
			'uncovered' => $uncovered,
			'memo' => $memo,
			'name' => NULL,
			'suggestedThirdParty' => $eThirdParty,
			'suggestedMethod' => ($method === NULL) ? new \payment\Method() : new \payment\Method(['fqn' => $method]),
		]);

		return new Suggestion(['source' => Suggestion::CASHFLOW, 'cashflow' => $eCashflow]);

	}

}
?>
