<?php
namespace taxReturn;

/**
 * La liasse fiscale du réel simplifié agricole (formulaire 2139), calculée depuis les comptes de
 * l'exercice, en lecture seule. Incrément 1 : les feuillets 2139-A (bilan) et 2139-B (compte de
 * résultat) jusqu'au résultat comptable FJ.
 *
 * Spécification validée le 24/09/2026 (règles R1 à R23), correspondance des comptes et des cases
 * en v2 validée le même jour (points K1 à K10), planche de l'incrément 1 validée le 24/09/2026.
 *
 * Trois règles portent tout le calcul :
 * - une case calculée est la somme des soldes de ses comptes, rien d'autre (R4) ; le compte est le
 *   numéro écrit dans l'écriture (`accountLabel`), jamais le compte du plan qu'elle référence
 *   (CL-48) : c'est ce que lisent la balance et le FEC ;
 * - un compte se rattache par le début de son numéro, le plus long l'emportant (R5) ;
 * - les comptes des classes 4 et 5 se classent compte par compte selon le sens de leur solde, et les
 *   comptes collectifs de tiers (401, 404, 411) tiers par tiers, sans compensation entre actif et
 *   passif (R6, article L123-19 du code de commerce).
 *
 * Les cases sont arrondies une à une à l'euro, et les totaux additionnent les cases arrondies (R12,
 * S4) : c'est ce que recalcule le formulaire en ligne, où l'on recopie. Les mêmes totaux sont aussi
 * tenus au centime, pour dire si un écart entre l'actif et le passif ne vient que des arrondis.
 *
 * Tout est pur hormis load(), getBalances(), getThirdPartyBalances() et getDescriptions() : le calcul se
 * teste sans base (TaxReturn.t.php).
 */
class TaxReturnLib {

	/**
	 * Les formulaires de la liasse, que fixent le régime et l'impôt (getForm()).
	 */
	const FORM_2139 = '2139';
	const FORM_2143 = '2143';
	const FORM_2065_2033 = '2065-2033';
	const FORM_2065_2050 = '2065-2050';

	/**
	 * Les liasses qui partent aux impôts en EDI-TDFC depuis Ouvretaferme.
	 */
	const FORMS_EDI = [self::FORM_2065_2033, self::FORM_2143];

	/**
	 * Les formulaires produits, avec la classe de leur correspondance, le seul millésime connu de chacun (R2)
	 * et la version de la photo de son dépôt (DepositLib::getFromPhoto()). Un exercice clos en 2025 se déclare
	 * sur le formulaire de 2026. Un formulaire absent de la table n'est pas produit : la liasse le nomme, sans
	 * le calculer.
	 */
	const FORMS = [
		self::FORM_2139 => ['class' => Form2139_2026Lib::class, 'year' => 2026, 'photoVersion' => 15],
		self::FORM_2065_2033 => ['class' => Form2033_2026Lib::class, 'year' => 2026, 'photoVersion' => 5],
		self::FORM_2143 => ['class' => Form2143_2026Lib::class, 'year' => 2026, 'photoVersion' => 4],
	];

	/**
	 * Mois à partir duquel le millésime de l'année est attendu dans le code : la DGFiP publie la 2139-SD en
	 * février (le 09/02/2026 pour le millésime 2026), et mars lui laisse le retard qu'elle prend parfois, comme
	 * aux formulaires de TVA (CerfaLib::PUBLICATION_MONTH).
	 */
	const PUBLICATION_MONTH = 3;

	const VERSION_BEHIND = 'behind';
	const VERSION_AHEAD = 'ahead';

	/**
	 * Ce que dit une liasse qui n'est comparée à rien : un dépôt remplacé ou revenu au brouillon ne dit
	 * plus rien de la comptabilité d'aujourd'hui (R123).
	 */
	const NO_CHANGES = ['cases' => [], 'net' => [], 'fixedAssets' => [], 'disposals' => [], 'provisions' => [], 'excess' => [], 'shares' => []];

	/**
	 * Les ventes de produits finis et leurs rabais restés en 701, en 7091 ou en 709 non subdivisé,
	 * hors des comptes 7011 à 7014 : ils ne vont dans aucune case de EA à EE, mais comptent dans EP
	 * (S5, K4). Ce n'est pas une case du formulaire, d'où un code qui ne ressemble à aucun code du
	 * Cerfa.
	 */
	const UNVENTILATED_SALES = 'sales701';

	/**
	 * Le résultat de l'activité annexe déclarée à part (chantier multi-activités, bout 8), que le 2139-B ne
	 * compte pas et que le bilan garde : CE reste le résultat de toute la structure, et le bilan s'équilibre.
	 * Comme UNVENTILATED_SALES, ce n'est pas une case du formulaire.
	 */
	const ANCILLARY_RESULT = 'ancillary';

	/**
	 * Ce que la liasse fait de l'activité annexe (article 75 du CGI) :
	 * - `NONE` : rien à décider, l'exercice n'a ni compte rangé écrit ni fiche affectée ;
	 * - `MISSING` : l'entreprise individuelle n'a pas dit si elle la rattache, la porte reste fermée ;
	 * - `INCOMPLETE` : il manque à la société de quoi lire ses seuils ;
	 * - `ATTACHED` : rattachée au bénéfice agricole, la liasse porte tout ;
	 * - `DETACHED` : déclarée à part, le 2139-B ne la compte pas ;
	 * - `CORPORATE_TAX` : la société passe à l'impôt sur les sociétés, l'exercice n'a pas de 2139.
	 */
	const ANCILLARY_NONE = 'none';
	const ANCILLARY_MISSING = 'missing';
	const ANCILLARY_INCOMPLETE = 'incomplete';
	const ANCILLARY_ATTACHED = 'attached';
	const ANCILLARY_DETACHED = 'detached';
	const ANCILLARY_CORPORATE_TAX = 'corporate-tax';

	/** Les états qui ferment la liasse, la page disant pourquoi. */
	const ANCILLARY_CLOSED = [self::ANCILLARY_MISSING, self::ANCILLARY_INCOMPLETE, self::ANCILLARY_CORPORATE_TAX];

	/**
	 * Les écrans de la page de la liasse (getScreen()) : la liasse elle-même, ou ce qui la ferme.
	 */
	const SCREEN_TAX_RETURN = 'taxReturn';
	const SCREEN_FORM_2033 = 'form2033';
	const SCREEN_FORM_2143 = 'form2143';
	const SCREEN_MICRO_CORPORATE = 'microCorporate';
	const SCREEN_NOT_PRODUCED = 'notProduced';
	const SCREEN_NO_RETURN = 'noReturn';
	const SCREEN_PLAN = 'plan';
	const SCREEN_ANCILLARY_CORPORATE = 'ancillaryCorporate';
	const SCREEN_ANCILLARY_INCOMPLETE = 'ancillaryIncomplete';
	const SCREEN_GATE = 'gate';

	/**
	 * L'écran de chaque formulaire produit, que lit aussi une liasse déposée (getScreen(), getScreenForm()).
	 */
	const FORM_SCREENS = [
		self::FORM_2139 => self::SCREEN_TAX_RETURN,
		self::FORM_2065_2033 => self::SCREEN_FORM_2033,
		self::FORM_2143 => self::SCREEN_FORM_2143,
	];

	/**
	 * 169, primes de remboursement des emprunts, est un compte d'actif que le 2139-A ne prévoit nulle
	 * part : le préfixe 16 le mettrait en CS, où il minorerait les dettes sans écart visible (Y3,
	 * arbitrage du 29/09/2026). Son solde bloque le dépôt, par le contrôle `bondPremium`.
	 */
	const BOND_PREMIUM = ['169'];

	/**
	 * e10 : les avances aux cultures, que getCropAdvancesGap() cherche face à un 603.
	 */
	const CROP_ADVANCE_ACCOUNTS = ['3114', '3115'];

	/**
	 * 79, transferts de charges, garde sa case par ACCOUNTS : 796 en FE, 797 en FF, les autres en EN. Le
	 * règlement ANC 2022-06 retire les transferts de charges du plan comptable (son article 1) pour les
	 * exercices ouverts à compter du 1er janvier 2025 : sur ces exercices, un solde sur l'un d'eux n'a
	 * plus de compte où se tenir, et le contrôle `chargeTransfer` demande de le reclasser selon sa
	 * nature (K11).
	 */
	const CHARGE_TRANSFER = ['79'];

	/** La date d'application du règlement ANC 2022-06, la même que pour les comptes exceptionnels qu'il retire. */
	const CHARGE_TRANSFER_FROM = \account\AccountSetting::EXCEPTIONAL_CLASSES_CLOSED_FROM;

	/**
	 * 18, comptes de liaison des établissements, va en CS avec les dettes, mais ne devrait jamais
	 * porter de solde dans des comptes annuels (ANC 2022-06, 186 et 187 se soldent) : le contrôle
	 * `liaison` le signale (Y3).
	 */
	const LIAISON = ['18'];

	/**
	 * Le « dont versé » du capital d'une société (Y17, R11), sans lettre sur le formulaire : son code est
	 * celui de la donnée EDI (2139A FX). Il se lit au solde de 1013, capital souscrit appelé versé, quand
	 * le plan de la structure le subdivise ; sinon au capital (101) moins ce qui n'est pas versé, le capital
	 * souscrit non appelé (109) et les versements restant à effectuer (4562), ce que dit PRECOMPUTED. Le
	 * repli part de 101 et non de CA, qui déduit déjà 109 et reprend 108 (K6). Une entreprise individuelle
	 * n'a pas de capital versé : la case n'existe que pour une société.
	 */
	const PAID_CAPITAL = 'FX';
	const PAID_CAPITAL_CALLED = '1013';

	/**
	 * La suite commune des pages de la liasse, une fois la structure chargée et son accès à la comptabilité validé par la
	 * page elle-même : l'exercice, son formulaire et l'écran qu'il ouvre, le dépôt en vigueur.
	 */
	public static function load(\stdClass $data): void {

		if($data->eStructure->usesAccounting() === FALSE) {
			throw new \RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
		}

		$data->eFinancialYear = $data->eStructure['eFinancialYear'];

		if(
			$data->eFinancialYear->empty() or
			$data->eFinancialYear->acceptTaxReturnScreen() === FALSE
		) {
			throw new \NotExistsAction();
		}

		$data->hasVat = \structure\ConfigurationLib::getConfigurationForDate($data->eStructure, 'hasVat', $data->eFinancialYear['startDate']);

		// Y5 : la 2139 ne se remplit que depuis le plan comptable agricole (arbitrage du 29/09/2026)
		$data->isAgricultural = ($data->eFinancialYear['plan'] === \financialYear\FinancialYear::AGRICULTURAL);

		// Bout 8 du chantier multi-activités : l'activité annexe déclarée à part sort du 2139-B, et l'état se lit une
		// fois pour tous les calculs de la requête
		$data->article75 = \overview\ThresholdLib::getArticle75($data->eStructure, $data->eFinancialYear);
		$data->ancillary = self::getAncillary($data->eFinancialYear, $data->article75);

		$data->eDeposit = DepositLib::getCurrent($data->eFinancialYear);
		$data->isDeposited = $data->eDeposit->notEmpty();

		// Le formulaire du régime et de l'impôt saisis, sans l'activité annexe : la porte n'enregistre que pour la
		// 2139 ou un impôt pas encore saisi, et l'écran d'un formulaire non produit le nomme
		$data->form = self::getForm($data->eFinancialYear);

		$data->screen = self::getScreen($data->eFinancialYear, $data->hasVat, $data->ancillary, $data->isDeposited ? $data->eDeposit->getForm() : NULL);
		$data->isGateOpen = ($data->screen === self::SCREEN_TAX_RETURN);
		$data->isForm2033 = ($data->screen === self::SCREEN_FORM_2033);
		$data->isForm2143 = ($data->screen === self::SCREEN_FORM_2143);
		$data->formShown = self::getScreenForm($data->screen);

		// Les feuillets lisent sur l'exercice s'ils s'affichent depuis une photo (TaxReturnUi::isPhoto())
		$data->eFinancialYear['eDepositShown'] = new Deposit();

		// Le menu d'un numéro de compte paraît sur la liasse et sur chacun de ses détails
		$data->eStructure['loans'] = \loan\LoanSetting::acceptLinks($data->eStructure) ? \loan\LoanLib::getByAccounts() : [];

	}

	/**
	 * Le solde de chaque numéro de compte écrit dans les écritures de l'exercice, débit moins
	 * crédit. Borné aux écritures de l'exercice comme le bilan, sauf pour les comptes collectifs de tiers
	 * (getThirdPartyBalances()), et comme le compte de résultat (BalanceSheetLib, IncomeStatementLib),
	 * pour que les cases retombent sur leurs lignes (R8). Une seule requête groupée : le temps ne dépend
	 * que du nombre de comptes (CL-08).
	 */
	public static function getBalances(\financialYear\FinancialYear $eFinancialYear): array {

		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel',
				'balance' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->group('accountLabel')
			->getCollection();

		$balances = [];

		foreach($cOperation as $eOperation) {

			$balance = round($eOperation['balance'], 2);

			if($balance !== 0.0) {
				$balances[(string)$eOperation['accountLabel']] = $balance;
			}

		}

		ksort($balances, SORT_STRING);

		return $balances;

	}

	/**
	 * Les soldes des comptes collectifs de tiers (401, 404, 411) tels que le bilan les juge
	 * (BalanceSheetLib::getSupplierCustomerBalances()) : pour chaque numéro, la somme des tiers débiteurs,
	 * puis celle des tiers créditeurs. Un numéro dont les tiers se compensent exactement y figure, quand
	 * getBalances() ne le rend pas.
	 *
	 * Le bilan lit ces comptes par exercice, getBalances() par dates : une écriture datée hors de son
	 * exercice les sépare. L'écart est rangé selon son sens comme un solde sans tiers, pour que chaque tiers
	 * reste où le bilan le met et que la somme d'un numéro soit son solde. L'actif et le passif portent alors
	 * jusqu'à deux fois le montant de cette écriture.
	 *
	 * @param array<string, float> $balances Les soldes de getBalances()
	 * @return array<string, list<float>>
	 */
	public static function getThirdPartyBalances(\financialYear\FinancialYear $eFinancialYear, array $balances): array {

		$amounts = [];

		foreach(\overview\BalanceSheetLib::getSupplierCustomerBalances($eFinancialYear) as $eOperation) {
			$amounts[$eOperation['accountLabel']][] = round($eOperation['amount'], 2);
		}

		$amounts += array_fill_keys(array_keys($balances), []);
		$balances += array_fill_keys(array_keys($amounts), 0.0);

		$thirdPartyBalances = [];

		foreach($amounts as $accountLabel => $thirdPartyAmounts) {

			if(self::startsWith((string)$accountLabel, \account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES) === FALSE) {
				continue;
			}

			$thirdPartyAmounts[] = round($balances[$accountLabel] - array_sum($thirdPartyAmounts), 2);

			$debit = round(array_sum(array_filter($thirdPartyAmounts, fn($amount) => $amount > 0.0)), 2);
			$credit = round(array_sum(array_filter($thirdPartyAmounts, fn($amount) => $amount < 0.0)), 2);

			$thirdPartyBalances[$accountLabel] = array_values(array_filter([$debit, $credit], fn($amount) => $amount !== 0.0));

		}

		return $thirdPartyBalances;

	}

	/**
	 * Les mouvements de l'exercice par compte, à-nouveaux à part : le 2139-Bis et le 2139-E séparent
	 * ce qui vient de l'exercice précédent de ce que l'exercice a doté ou repris (R33, R45).
	 *
	 * - `opening` : le solde des à-nouveaux, débit moins crédit ;
	 * - `debit`, `credit` : les mouvements de l'exercice hors à-nouveaux.
	 */
	public static function getMovements(\financialYear\FinancialYear $eFinancialYear): array {

		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel',
				'opening' => new \Sql('SUM(IF(isOpening, IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount), 0))', 'float'),
				'debit' => new \Sql('SUM(IF(isOpening = 0 AND type = "'.\journal\Operation::DEBIT.'", amount, 0))', 'float'),
				'credit' => new \Sql('SUM(IF(isOpening = 0 AND type = "'.\journal\Operation::CREDIT.'", amount, 0))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->group('accountLabel')
			->getCollection();

		$movements = [];

		foreach($cOperation as $eOperation) {
			$movements[(string)$eOperation['accountLabel']] = [
				'opening' => round($eOperation['opening'], 2),
				'debit' => round($eOperation['debit'], 2),
				'credit' => round($eOperation['credit'], 2),
			];
		}

		ksort($movements, SORT_STRING);

		return $movements;

	}

	/**
	 * Ce que le cadre II du 2033-C lit des comptes 28 au-delà de leurs mouvements, par compte, hors à-nouveaux :
	 *
	 * - `dotations` : les crédits d'une pièce qui débite un compte 68, seuls à entrer dans la colonne des
	 *   augmentations, que le Cerfa intitule « dotations de l'exercice » (68 exceptionnels compris) ;
	 * - `transfers` : les débits d'une pièce qui crédite aussi un compte 28 sans débiter de compte 68, un virement
	 *   d'un compte d'amortissement à un autre, que le cadre II n'a aucune colonne pour recevoir.
	 *
	 * Les lignes d'une pièce partagent leur `hash`.
	 *
	 * @return array{dotations: array<string, float>, transfers: array<string, float>}
	 */
	public static function getAmortizationMovements(\financialYear\FinancialYear $eFinancialYear): array {

		$amortizationClass = \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'%';

		// Une requête citée ne sert qu'une fois : chaque citation des pièces de dotation en monte une
		$getDotationSql = fn() => new \journal\OperationModel()
			->select(['hash'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereType(\journal\Operation::DEBIT)
			->whereAccountLabel('LIKE', \account\AccountSetting::CHARGE_DEPRECIATION_PROVISION_ACCOUNT_CLASS.'%')
			->getSql();

		$mOperationCredit = new \journal\OperationModel()
			->select(['hash'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereType(\journal\Operation::CREDIT)
			->whereAccountLabel('LIKE', $amortizationClass);

		$cOperationDotation = \journal\Operation::model()
			->select([
				'accountLabel',
				'amount' => new \Sql('SUM(amount)', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereType(\journal\Operation::CREDIT)
			->whereAccountLabel('LIKE', $amortizationClass)
			->whereHash('IN', $getDotationSql())
			->group('accountLabel')
			->getCollection();

		$cOperationTransfer = \journal\Operation::model()
			->select([
				'accountLabel',
				'amount' => new \Sql('SUM(amount)', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereType(\journal\Operation::DEBIT)
			->whereAccountLabel('LIKE', $amortizationClass)
			->whereHash('IN', $mOperationCredit->getSql())
			->whereHash('NOT IN', $getDotationSql())
			->group('accountLabel')
			->getCollection();

		$movements = ['dotations' => [], 'transfers' => []];

		foreach(['dotations' => $cOperationDotation, 'transfers' => $cOperationTransfer] as $key => $cOperation) {
			foreach($cOperation as $eOperation) {
				$movements[$key][(string)$eOperation['accountLabel']] = round($eOperation['amount'], 2);
			}
		}

		return $movements;

	}

	/**
	 * La dotation aux amortissements dérogatoires passée au 687 nu, que le produit écrivait avant le 68725, et qui entre au
	 * 5F du 2149 comme lui (Cerfa 2149-SD, « Dont dotations et reprises […] exceptionnelles 5F 5G », sous le total général
	 * qui comprend la ligne des amortissements dérogatoires). Le 687 nu n'a pas de nature propre : elle se lit à la
	 * contrepartie de la pièce. Une pièce qui mouvemente le 145 dote le dérogatoire, et le net du 687 nu (débit moins
	 * crédit) compte, borné au net du 145 (crédit moins débit) de la même pièce : une extourne se retranche, comme au 6872
	 * que computeMovements() lit au net. Une pièce dont la contrepartie est un 28 porte un amortissement exceptionnel, et
	 * reste dehors comme le 6871. Hors à-nouveaux.
	 */
	public static function getExcessChargeBare(\financialYear\FinancialYear $eFinancialYear): float {

		$chargeLabel = \account\AccountLabelLib::pad((string)\account\AccountSetting::CHARGE_AMORTIZATION_EXCEPTIONAL_ACCOUNT_CLASS);
		$excessClass = \account\AccountSetting::EXCESS_AMORTIZATION_CLASS.'%';
		$balance = new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount))', 'float');

		$mOperationCharge = new \journal\OperationModel()
			->select(['hash'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereAccountLabel($chargeLabel);

		$mOperationExcess = new \journal\OperationModel()
			->select(['hash'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereAccountLabel('LIKE', $excessClass);

		$cOperationCharge = \journal\Operation::model()
			->select([
				'hash',
				'balance' => $balance,
			])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereAccountLabel($chargeLabel)
			->whereHash('IN', $mOperationExcess->getSql())
			->group('hash')
			->getCollection();

		$cOperationExcess = \journal\Operation::model()
			->select([
				'hash',
				'balance' => $balance,
			])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereAccountLabel('LIKE', $excessClass)
			->whereHash('IN', $mOperationCharge->getSql())
			->group('hash')
			->getCollection();

		// Le 145 se lit au crédit : son solde débiteur est l'opposé de sa dotation
		$excesses = [];

		foreach($cOperationExcess as $eOperation) {
			$excesses[(string)$eOperation['hash']] = -$eOperation['balance'];
		}

		// Chaque pièce du premier relevé mouvemente le 145, donc figure au second. Les deux nets d'une pièce ne se bornent
		// qu'entre montants de même sens, au plus petit des deux en valeur absolue ; des sens contraires ou un net nul ne
		// comptent pas. Les nets des pièces se somment sur l'exercice, une extourne passée à part comprise.
		$amount = 0.0;

		foreach($cOperationCharge as $eOperation) {

			$charge = $eOperation['balance'];
			$excess = $excesses[(string)$eOperation['hash']];

			if($charge > 0 and $excess > 0) {
				$amount += min($charge, $excess);
			} else if($charge < 0 and $excess < 0) {
				$amount += max($charge, $excess);
			}

		}

		// Un net négatif se rend tel quel : computeMovements() l'ajoute aux nets du 6872, et le 5F se lit sur leur somme
		return round($amount, 2);

	}

	/**
	 * Le coût des immobilisations acquises ou créées dans l'exercice (182), que la notice limite aux acquisitions et à
	 * la production immobilisée (72) : les débits des comptes d'immobilisation, hors à-nouveaux, sans les prêts ni les
	 * dépôts (Form2033_2026Lib::ACQUIRED_EXCLUDED). Les augmentations du cadre I comptent aussi les virements de poste
	 * à poste, qui ne sont pas des acquisitions : une pièce qui ne mouvemente que des comptes d'immobilisation, comme
	 * une immobilisation en cours passée à son compte définitif, reste hors de 182. Un acompte (238) compte donc à son
	 * versement, son passage au compte définitif étant un virement. Une ligne sans pièce ne se prouve pas virement, et
	 * compte.
	 */
	public static function getAcquired(\financialYear\FinancialYear $eFinancialYear): float {

		$assetClass = \account\AccountSetting::ASSET_GENERAL_CLASS.'%';
		$amortizationClass = \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'%';
		$depreciationClass = \account\AccountSetting::ASSET_DEPRECIATION_CLASS.'%';

		// Une pièce qui n'est pas un virement porte au moins une ligne hors des comptes d'immobilisation
		$mOperationOther = new \journal\OperationModel()
			->select(['hash'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->or(
				fn() => $this->whereAccountLabel('NOT LIKE', $assetClass),
				fn() => $this->whereAccountLabel('LIKE', $amortizationClass),
				fn() => $this->whereAccountLabel('LIKE', $depreciationClass),
			);

		$mOperation = \journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereType(\journal\Operation::DEBIT)
			->whereAccountLabel('LIKE', $assetClass)
			->whereAccountLabel('NOT LIKE', $amortizationClass)
			->whereAccountLabel('NOT LIKE', $depreciationClass)
			->or(
				fn() => $this->whereHash(NULL),
				fn() => $this->whereHash('IN', $mOperationOther->getSql()),
			);

		foreach(Form2033_2026Lib::ACQUIRED_EXCLUDED as $class) {
			$mOperation->whereAccountLabel('NOT LIKE', $class.'%');
		}

		return round($mOperation->getValue(new \Sql('COALESCE(SUM(amount), 0)', 'float')), 2);

	}

	/**
	 * Ce que la liasse fait de l'activité annexe de l'exercice (chantier multi-activités, bout 8), et les soldes
	 * que le 2139-B ne compte pas quand elle est déclarée à part.
	 *
	 * L'entreprise individuelle choisit chaque année (BOI-BA-CHAMP-10-40 § 340), sauf au-delà des seuils, où
	 * elle déclare à part de droit (§ 450). La société ne choisit pas : ses seuils décident, et ses recettes
	 * commerciales au-delà la font passer à l'impôt sur les sociétés pour tout l'exercice (§ 460, § 470).
	 *
	 * `isChosen` dit que l'état vient de la réponse de l'entreprise individuelle, qu'elle peut donc changer.
	 *
	 * @param array $article75 La carte de l'article 75 sous sa clé, ou rien (ThresholdLib::getArticle75())
	 * @return array{state: string, isChosen: bool, balances: array<string, float>}
	 */
	public static function getAncillary(\financialYear\FinancialYear $eFinancialYear, array $article75): array {

		$none = ['state' => self::ANCILLARY_NONE, 'isChosen' => FALSE, 'balances' => []];

		if($eFinancialYear->acceptAncillaryResult() === FALSE) {
			return $none;
		}

		$categories = [];

		foreach(\account\AccountLib::getClassesByIncomeCategory($eFinancialYear) as $category => $classes) {
			foreach($classes as $class) {
				$categories[(string)$class] = $category;
			}
		}

		$cAncillary = \asset\AncillaryLib::getByFinancialYear($eFinancialYear);
		$shared = \account\AccountLib::getShared($eFinancialYear);

		if($categories === [] and $cAncillary->empty() and $shared === []) {
			return $none;
		}

		$balances = self::getAncillaryBalances($eFinancialYear, $categories, $cAncillary, $shared);

		if($balances === [] and $cAncillary->empty()) {
			return $none;
		}

		$threshold = $article75[\overview\ThresholdLib::ARTICLE_75] ?? NULL;
		$isOver = ($threshold !== NULL and $threshold['state'] === \overview\ThresholdLib::OVER);

		$state = self::getAncillaryState($eFinancialYear, $threshold, $isOver);

		return [
			'state' => $state,
			'isChosen' => ($eFinancialYear->isIndividual() and $isOver === FALSE),
			'balances' => ($state === self::ANCILLARY_DETACHED) ? $balances : [],
		];

	}

	private static function getAncillaryState(\financialYear\FinancialYear $eFinancialYear, ?array $threshold, bool $isOver): string {

		if($eFinancialYear->isIndividual()) {

			if($isOver) {
				return self::ANCILLARY_DETACHED;
			}

			return match($eFinancialYear['ancillaryAttached']) {
				NULL => self::ANCILLARY_MISSING,
				TRUE => self::ANCILLARY_ATTACHED,
				FALSE => self::ANCILLARY_DETACHED,
			};

		}

		if($threshold === NULL) {
			return self::ANCILLARY_ATTACHED;
		}

		return match($threshold['state']) {
			\overview\ThresholdLib::UNDER => self::ANCILLARY_ATTACHED,
			\overview\ThresholdLib::INCOMPLETE => self::ANCILLARY_INCOMPLETE,
			\overview\ThresholdLib::OVER => match($threshold['consequence']) {
				\overview\ThresholdLib::CONSEQUENCE_CORPORATE_TAX => self::ANCILLARY_CORPORATE_TAX,
				\overview\ThresholdLib::CONSEQUENCE_SEPARATE => self::ANCILLARY_DETACHED,
			},
		};

	}

	/**
	 * Les soldes de l'activité annexe par numéro écrit, débit moins crédit comme getBalances(), que le libellé
	 * range dans la même case. Les comptes rangés se lisent au numéro exact du plan (`accountNumber`), comme le
	 * résultat de l'annexe : un sous-compte non rangé n'hérite pas de la catégorie de son parent. La lecture
	 * se borne par l'exercice et non par ses dates, pour passer par l'index (financialYear, accountLabel).
	 *
	 * Un compte de dotation rangé dans une catégorie qui a une fiche affectée ne sort pas : la fiche porte la
	 * part de l'annexe (B5-P2). Cette part est la dotation écrite sur l'exercice, à la clôture ou à la cession,
	 * jamais celle que projette le plan d'un exercice ouvert : la liasse ne retire que ce que le 681 porte
	 * vraiment, et jamais au-delà de son solde, pour qu'aucune case ne passe sous zéro.
	 *
	 * Un compte de charge partagée sort pour sa part (bout 10), libellé par libellé : chacun perd la même
	 * fraction de son propre solde, et aucun ne passe donc sous zéro.
	 *
	 * @param array<string, string> $categories La catégorie de chaque compte rangé
	 * @param array<string, array{category: string, partPercent: float}> $shared La part de chaque compte de charge partagée (AccountLib::getShared())
	 * @return array<string, float>
	 */
	public static function getAncillaryBalances(\financialYear\FinancialYear $eFinancialYear, array $categories, \Collection $cAncillary, array $shared): array {

		$balances = [];

		if($categories !== [] or $shared !== []) {

			$assetCategories = array_unique($cAncillary->getColumn('incomeCategory'));

			$cOperation = \journal\Operation::model()
				->select([
					'accountNumber',
					'accountLabel',
					'balance' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount))', 'float'),
				])
				->whereFinancialYear($eFinancialYear)
				->whereAccountNumber('IN', array_merge(array_keys($categories), array_keys($shared)))
				->group(['accountNumber', 'accountLabel'])
				->getCollection();

			foreach($cOperation as $eOperation) {

				$class = (string)$eOperation['accountNumber'];
				$accountLabel = (string)$eOperation['accountLabel'];

				// La part s'arrondit par libellé, puisque c'est le libellé qui sort de la liasse, quand le résultat de
				// l'annexe l'arrondit par compte : l'écart d'un centime qui peut en naître disparait dans la liasse,
				// qui se déclare en euros entiers
				if(array_key_exists($class, $shared)) {
					$balances[$accountLabel] ??= 0.0;
					$balances[$accountLabel] += round($eOperation['balance'] * $shared[$class]['partPercent'] / 100, 2);
					continue;
				}

				if(
					str_starts_with($class, \account\AccountSetting::ASSETS_AMORTIZATION_CHARGE_CLASS) and
					in_array($categories[$class], $assetCategories, TRUE)
				) {
					continue;
				}

				$balances[$accountLabel] ??= 0.0;
				$balances[$accountLabel] += $eOperation['balance'];

			}

		}

		$balances = self::addAncillaryAmortization($eFinancialYear, $cAncillary, $balances);

		$balances = array_filter(array_map(fn($balance) => round($balance, 2), $balances), fn($balance) => $balance !== 0.0);

		ksort($balances, SORT_STRING);

		return $balances;

	}

	/**
	 * La part de l'annexe dans la dotation écrite des fiches affectées, posée sur les numéros de dotation de
	 * l'exercice dans l'ordre, chacun jusqu'à ce qu'il lui reste.
	 */
	private static function addAncillaryAmortization(\financialYear\FinancialYear $eFinancialYear, \Collection $cAncillary, array $balances): array {

		if($cAncillary->empty()) {
			return $balances;
		}

		$cAmortization = \asset\Amortization::model()
			->select([
				'asset',
				'amount' => new \Sql('SUM(amount)', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereType(\asset\Amortization::ECONOMIC)
			->whereAsset('IN', $cAncillary->getColumnCollection('asset')->getIds())
			->group('asset')
			->getCollection();

		$amortizations = [];

		foreach($cAmortization as $eAmortization) {
			$amortizations[$eAmortization['asset']['id']] = $eAmortization['amount'];
		}

		$part = 0.0;

		foreach($cAncillary as $eAncillary) {

			$assetId = $eAncillary['asset']['id'];

			if(array_key_exists($assetId, $amortizations)) {
				$part += round($amortizations[$assetId] * $eAncillary['partPercent'] / 100, 2);
			}

		}

		if($part <= 0.0) {
			return $balances;
		}

		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel',
				'balance' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSETS_AMORTIZATION_CHARGE_CLASS.'%')
			->group('accountLabel')
			->sort(['accountLabel' => SORT_ASC])
			->getCollection();

		foreach($cOperation as $eOperation) {

			$accountLabel = (string)$eOperation['accountLabel'];
			$removed = $balances[$accountLabel] ?? 0.0;
			$available = round($eOperation['balance'] - $removed, 2);

			if($available <= 0.0) {
				continue;
			}

			$amount = min($part, $available);

			$balances[$accountLabel] = $removed + $amount;
			$part = round($part - $amount, 2);

			if($part === 0.0) {
				break;
			}

		}

		return $balances;

	}

	/**
	 * Les soldes de l'exercice sans ceux de l'activité annexe déclarée à part, que lisent la section B et la
	 * déclaration : le résultat fiscal de la 2139 est celui de l'activité agricole.
	 */
	public static function withoutAncillary(array $balances, array $ancillaryBalances): array {

		foreach($ancillaryBalances as $accountLabel => $balance) {

			$accountLabel = (string)$accountLabel;

			if(array_key_exists($accountLabel, $balances) === FALSE) {
				continue;
			}

			$balances[$accountLabel] = round($balances[$accountLabel] - $balance, 2);

			if($balances[$accountLabel] === 0.0) {
				unset($balances[$accountLabel]);
			}

		}

		return $balances;

	}

	/**
	 * e10 : les avances aux cultures, 3114 et 3115, dont la variation est passée contre un 603. La 2139
	 * attend ces produits en production stockée, EG, au compte 7135 (recueil ANC 2025, article 618-14 et
	 * liste des comptes agricoles : 713553 et 713554 face à 3114 et 3115). La liasse lit pourtant les
	 * écritures telles qu'elles sont passées, et le montant reste en ET : une alerte demande de les
	 * extourner (arbitrage du 29/09/2026). Les lignes d'une pièce partagent leur `hash`, et les
	 * à-nouveaux ne sont pas une variation. L'extourne d'inventaire que l'ouverture écrit en est une :
	 * elle partage le `hash` des à-nouveaux mais garde `isOpening` à FALSE, et lève l'alerte comme toute
	 * écriture de l'exercice (décision du 29/09/2026). Un solde nul ne lève rien, puisque c'est
	 * l'état d'une écriture extournée comme l'alerte le demande (relecture du 29/09/2026).
	 */
	public static function getCropAdvancesGap(\financialYear\FinancialYear $eFinancialYear): array {

		$mOperationStock = new \journal\OperationModel()
			->select(['hash'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->where(new \Sql('SUBSTRING(accountLabel, 1, 4)'), 'IN', self::CROP_ADVANCE_ACCOUNTS);

		$eOperation = \journal\Operation::model()
			->select([
				'balance' => new \Sql('IFNULL(SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount)), 0)', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereAccountLabel('LIKE', \account\AccountSetting::STOCK_VARIATION_SUPPLIES_CLASS.'%')
			->whereHash('IN', $mOperationStock->getSql())
			->get();

		$amount = round($eOperation['balance'], 2);

		if($amount === 0.0) {
			return [];
		}

		return [
			'amount' => $amount,
		];

	}

	/**
	 * Le libellé de chaque numéro écrit, pris au compte du plan de l'exercice le plus proche par le
	 * début du numéro, comme la balance. Un numéro sans compte correspondant reste sans libellé
	 * (CL-31).
	 */
	public static function getDescriptions(\financialYear\FinancialYear $eFinancialYear, array $accountLabels): array {

		$cAccount = \account\AccountLib::deferred(\structure\Structure::getConnected(), $eFinancialYear);

		$descriptions = [];

		foreach($accountLabels as $accountLabel) {

			$accountLabel = (string)$accountLabel;
			$descriptions[$accountLabel] = '';

			for($length = mb_strlen($accountLabel); $length >= 2; $length--) {

				$prefix = mb_substr($accountLabel, 0, $length);

				foreach([$prefix, rtrim($prefix, '0')] as $class) {

					if($class !== '' and $cAccount->offsetExists($class)) {
						$descriptions[$accountLabel] = $cAccount[$class]['description'];
						break 2;
					}

				}

			}

		}

		return $descriptions;

	}

	/**
	 * Les libellés que lisent les feuillets de la page : comptes non classés et lignes du cadre D.
	 */
	public static function getSheetDescriptions(\financialYear\FinancialYear $eFinancialYear, array $taxReturnData): array {

		return self::getDescriptions($eFinancialYear, array_merge(
			self::getControlAccounts($taxReturnData),
			array_keys($taxReturnData['fixedAssets']['rows'])
		));

	}

	/**
	 * Les libellés des comptes que nomment les contrôles : les comptes non classés, ceux de FM quand
	 * leur solde est créditeur (Y10) et ceux où se trouvent parfois les indemnités journalières, qu'aucune
	 * autre liste de la liasse ne porte.
	 */
	public static function getControlDescriptions(\financialYear\FinancialYear $eFinancialYear, array $taxReturnData): array {
		return self::getDescriptions($eFinancialYear, self::getControlAccounts($taxReturnData));
	}

	/**
	 * Les libellés des comptes que nomment la 2033 et ses contrôles : les comptes non classés, primes de
	 * remboursement comprises.
	 */
	public static function getForm2033Descriptions(\financialYear\FinancialYear $eFinancialYear, array $taxReturnData): array {

		return self::getDescriptions($eFinancialYear, array_merge(
			array_keys($taxReturnData['taxReturn']['unclassified']),
			array_keys($taxReturnData['gaps']['subsidiaryMissing'])
		));

	}

	private static function getControlAccounts(array $taxReturnData): array {

		$compensationCredit = $taxReturnData['result']['compensationCredit'];
		$replacementIncome = $taxReturnData['result']['replacementIncome'];
		$penalties = $taxReturnData['gaps']['penalties'];

		return array_merge(
			array_keys($taxReturnData['taxReturn']['unclassified']),
			($compensationCredit === []) ? [] : array_keys($compensationCredit['accounts']),
			($replacementIncome === []) ? [] : array_keys($replacementIncome['accounts']),
			($penalties === []) ? [] : array_keys($penalties['accounts'])
		);

	}

	/**
	 * La case d'un numéro de compte selon le sens de son solde, ou NULL s'il n'entre dans aucune (R10).
	 *
	 * @param class-string<FormLib> $formClass
	 */
	public static function getCase(string $accountLabel, float $balance, string $formClass = Form2139_2026Lib::class, bool $isAgriculturalPlan = TRUE, bool $hasExceptionalClassesClosed = TRUE): ?string {

		$type = ($balance > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;
		$rules = self::getRules($formClass, $isAgriculturalPlan, $hasExceptionalClassesClosed);

		$bare = self::getBare($accountLabel);

		if(array_key_exists($bare, $formClass::BARE)) {
			return $formClass::BARE[$bare];
		}

		for($length = mb_strlen($accountLabel); $length >= 1; $length--) {

			$prefix = mb_substr($accountLabel, 0, $length);

			if(in_array($prefix, $formClass::NOT_CLASSIFIED, TRUE)) {
				return NULL;
			}

			if(isset($rules[$prefix][$type])) {
				return $rules[$prefix][$type];
			}

			if(isset($rules[$prefix][''])) {
				return $rules[$prefix][''];
			}

		}

		return NULL;

	}

	/**
	 * Le préfixe vers les cases, par sens ('' pour les deux). Un préfixe qui n'a de case que dans un
	 * sens laisse le compte de l'autre sens chercher plus court : 4196 débiteur ne trouve rien à 4196
	 * et remonte à 419, qui le range en BC.
	 *
	 * @param class-string<FormLib> $formClass
	 */
	private static function getRules(string $formClass, bool $isAgriculturalPlan, bool $hasExceptionalClassesClosed): array {

		// Un seul tableau pour tous les formulaires, les deux plans et les deux côtés du règlement ANC 2022-06,
		// puisque le moteur est commun : la clé par classe, par plan et par règlement empêche la correspondance
		// de l'un de servir à l'autre
		static $rules = [];

		if(isset($rules[$formClass][$isAgriculturalPlan][$hasExceptionalClassesClosed]) === FALSE) {

			$rules[$formClass][$isAgriculturalPlan][$hasExceptionalClassesClosed] = [];

			foreach(self::getAccounts($formClass, $isAgriculturalPlan, $hasExceptionalClassesClosed) as $rule) {

				[$case, $prefixes] = $rule;
				$type = $rule[2] ?? '';

				foreach($prefixes as $prefix) {
					$rules[$formClass][$isAgriculturalPlan][$hasExceptionalClassesClosed][$prefix][$type] = $case;
				}

			}

		}

		return $rules[$formClass][$isAgriculturalPlan][$hasExceptionalClassesClosed];

	}

	/**
	 * Les règles d'un formulaire pour un plan comptable : les communes, puis celles du plan, puis celles d'un
	 * exercice ouvert avant le règlement ANC 2022-06, chacune l'emportant sur les précédentes pour un même préfixe.
	 *
	 * @param class-string<FormLib> $formClass
	 */
	public static function getAccounts(string $formClass, bool $isAgriculturalPlan, bool $hasExceptionalClassesClosed = TRUE): array {
		return array_merge(
			$formClass::ACCOUNTS,
			$isAgriculturalPlan ? $formClass::ACCOUNTS_AGRICULTURAL_PLAN : $formClass::ACCOUNTS_GENERAL_PLAN,
			$hasExceptionalClassesClosed ? [] : $formClass::ACCOUNTS_BEFORE_EXCEPTIONAL_CLASSES_CLOSED
		);
	}

	/**
	 * Les cases « dont » calculées d'un formulaire pour un plan comptable.
	 *
	 * @param class-string<FormLib> $formClass
	 */
	public static function getParts(string $formClass, bool $isAgriculturalPlan): array {
		return $formClass::PARTS + ($isAgriculturalPlan ? $formClass::PARTS_AGRICULTURAL_PLAN : $formClass::PARTS_GENERAL_PLAN);
	}

	/**
	 * Les feuillets depuis les soldes de getBalances().
	 *
	 * Chaque case calculée porte une valeur, zéro quand aucun compte ne l'alimente.
	 *
	 * - `amounts` : chaque case au centime, totaux compris, telle que la somme de ses comptes la donne ;
	 * - `cases` : chaque case arrondie à l'euro, les totaux additionnant les cases arrondies ;
	 * - `accounts` : pour chaque case calculée ou « dont », ses comptes et leur solde débit moins crédit ;
	 * - `unclassified` : les comptes qui portent un solde et n'entrent dans aucune case (R10) ;
	 * - `transfers` : chaque montant de `$transfers` tel qu'il a déplacé ses deux lignes, au centime, borné à ce que
	 *   porte la ligne qui cède.
	 *
	 * Un transfert passe avant les totaux, pour que le total de la ligne qui reçoit le compte et que celui de la
	 * ligne qui cède ne le compte plus.
	 *
	 * EK reste vide pour un exercice assujetti à la TVA : le remboursement forfaitaire « n'est accordé
	 * qu'aux exploitants agricoles qui ne sont pas imposés à la TVA » (BOI-TVA-SECT-80-60-10-10 § 10), et
	 * le 741, « Subventions d'exploitation » au plan général, reçoit alors des aides qui restent en EL.
	 *
	 * @param array<string, float> $ancillaryBalances Les soldes de l'activité annexe déclarée à part, par numéro écrit
	 * (getAncillary()) : ils sortent de leur case et de ses « dont » pour aller dans ANCILLARY_RESULT
	 * @param class-string<FormLib> $formClass
	 * @param bool $isAgriculturalPlan Le plan comptable de l'exercice, qui choisit les règles et les « dont » propres à un plan
	 * @param bool $hasExceptionalClassesClosed FinancialYear::hasExceptionalClassesClosed(), qui ajoute les règles d'avant le règlement ANC 2022-06
	 * @param array<string, float> $transfers Pour chaque case de FormLib::TRANSFERS, le montant qu'elle déplace, au centime
	 * @param array<string, list<float>> $thirdPartyBalances Les soldes de getThirdPartyBalances(), qui remplacent celui de leur
	 * numéro : un compte collectif dont des tiers sont débiteurs et d'autres créditeurs va dans deux cases
	 */
	public static function compute(array $balances, bool $hasVat = FALSE, array $ancillaryBalances = [], string $formClass = Form2139_2026Lib::class, bool $isAgriculturalPlan = TRUE, bool $hasExceptionalClassesClosed = TRUE, array $transfers = [], array $thirdPartyBalances = []): array {

		$parts = self::getParts($formClass, $isAgriculturalPlan);

		// BB, BK et BO ne sont alimentées par aucun compte : elles n'apparaissent qu'en colonne d'amortissements
		$codes = array_unique(array_merge(array_column(self::getAccounts($formClass, $isAgriculturalPlan), 0), array_keys($parts), array_keys($formClass::TRANSFERS), array_values($formClass::DEPRECIATIONS), [self::ANCILLARY_RESULT]));

		$amounts = array_fill_keys($codes, 0.0);
		$accounts = array_fill_keys($codes, []);
		$unclassified = [];

		// Un numéro dont les tiers se compensent exactement n'a pas de solde
		if(array_diff_key($thirdPartyBalances, $balances) !== []) {
			$balances += array_fill_keys(array_keys($thirdPartyBalances), 0.0);
			ksort($balances, SORT_STRING);
		}

		foreach($balances as $accountLabel => $balance) {

			$accountLabel = (string)$accountLabel;
			$caseBalances = $thirdPartyBalances[$accountLabel] ?? [$balance];

			if(array_key_exists($accountLabel, $ancillaryBalances)) {

				$amounts[self::ANCILLARY_RESULT] += self::sign(self::ANCILLARY_RESULT, $formClass) * $ancillaryBalances[$accountLabel];
				$accounts[self::ANCILLARY_RESULT][$accountLabel] = $ancillaryBalances[$accountLabel];

				$balance = round($balance - $ancillaryBalances[$accountLabel], 2);

				if($balance === 0.0) {
					continue;
				}

				$caseBalances = [$balance];

			}

			foreach($caseBalances as $caseBalance) {

				$case = self::getCase($accountLabel, $caseBalance, $formClass, $isAgriculturalPlan, $hasExceptionalClassesClosed);

				if($case === NULL) {
					$unclassified[$accountLabel] = $caseBalance;
				} else {
					$amounts[$case] += self::sign($case, $formClass) * $caseBalance;
					$accounts[$case][$accountLabel] = $caseBalance;
				}

				foreach($parts as $part => $prefixes) {

					if($part === 'EK' and $hasVat) {
						continue;
					}

					if(
						array_key_exists($part, $formClass::PARTS_SENSE) and
						$formClass::PARTS_SENSE[$part] !== (($caseBalance > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT)
					) {
						continue;
					}

					if(
						self::startsWith($accountLabel, $prefixes) or
						self::getBare($accountLabel) === ($formClass::PARTS_BARE[$part] ?? NULL)
					) {
						$amounts[$part] += self::sign($part, $formClass) * $caseBalance;
						$accounts[$part][$accountLabel] = $caseBalance;
					}

				}

			}

		}

		foreach($transfers as $part => $amount) {

			[$from, $to] = $formClass::TRANSFERS[$part];

			// Le montant vient du registre : il ne déplace que ce que la ligne qui cède porte, et l'écart se signale
			$amount = min($amount, max(0.0, $amounts[$from]));
			$transfers[$part] = $amount;

			$amounts[$from] -= $amount;
			$amounts[$to] += $amount;
			$amounts[$part] = $amount;

		}

		$amounts = array_map(fn($amount) => round($amount, 2), $amounts);
		$cases = array_map(fn($amount) => (int)round($amount), $amounts);

		foreach($formClass::TOTALS as $total => $components) {

			$amounts[$total] = 0.0;
			$cases[$total] = 0;

			foreach($components as $component => $sign) {
				$amounts[$total] += $sign * $amounts[$component];
				$cases[$total] += $sign * $cases[$component];
			}

			$amounts[$total] = round($amounts[$total], 2);

		}

		$net = [];

		foreach($formClass::DEPRECIATIONS as $gross => $depreciation) {
			$net[$gross] = $cases[$gross] - $cases[$depreciation];
		}

		return [
			'amounts' => $amounts,
			'cases' => $cases,
			'net' => $net,
			'accounts' => $accounts,
			'unclassified' => $unclassified,
			'transfers' => array_map(fn($amount) => round($amount, 2), $transfers),
		];

	}

	/**
	 * Les soldes d'une case sur deux colonnes, comme la balance : la somme des soldes débiteurs et
	 * celle des soldes créditeurs, chacune en positif.
	 */
	public static function getSums(array $accounts): array {

		$sums = [
			\journal\Operation::DEBIT => 0.0,
			\journal\Operation::CREDIT => 0.0,
		];

		foreach($accounts as $balance) {
			$sums[($balance > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT] += abs($balance);
		}

		return array_map(fn($sum) => round($sum, 2), $sums);

	}

	/**
	 * Une case qui se lit au crédit : passif, produits, amortissements et provisions.
	 *
	 * @param class-string<FormLib> $formClass
	 */
	public static function isCredit(string $code, string $formClass = Form2139_2026Lib::class): bool {
		return in_array($code, $formClass::CREDIT, TRUE);
	}

	/**
	 * Un SIREN de neuf chiffres dont la clé de Luhn est juste : un chiffre sur deux doublé en partant de
	 * la droite, les chiffres des produits additionnés, et la somme divisible par 10. Les fiches d'un
	 * associé personne morale et d'une filiale refusent une clé fausse à la saisie, et le contrôle 030/031
	 * de la liasse la signale sur les fiches enregistrées avant. Neuf zéros passent la clé, et le contrôle
	 * 08B de la DGFiP les rejette.
	 */
	public static function checkSirenKey(string $siren): bool {

		if(
			preg_match('/^[0-9]{9}$/', $siren) === 0 or
			$siren === '000000000'
		) {
			return FALSE;
		}

		$sum = 0;

		foreach(str_split($siren) as $position => $digit) {

			$value = (int)$digit * (($position % 2 === 1) ? 2 : 1);
			$sum += ($value > 9) ? $value - 9 : $value;

		}

		return ($sum % 10 === 0);

	}

	/**
	 * La clé de Luhn d'un SIRET, sur ses quatorze chiffres. Les établissements de La Poste (SIREN
	 * 356000000) sont trop nombreux pour elle : hors de son siège, qui la respecte, l'INSEE leur
	 * applique une somme des chiffres divisible par 5. Un SIREN de neuf zéros passe la clé, et le contrôle
	 * 08B de la DGFiP le rejette.
	 */
	public static function checkSiretKey(string $siret): bool {

		$siret = preg_replace('/\s+/', '', $siret);

		if(
			preg_match('/^[0-9]{14}$/', $siret) === 0 or
			str_starts_with($siret, '000000000')
		) {
			return FALSE;
		}

		$sum = 0;

		foreach(str_split($siret) as $position => $digit) {

			$value = (int)$digit * (($position % 2 === 0) ? 2 : 1);
			$sum += ($value > 9) ? $value - 9 : $value;

		}

		return (
			$sum % 10 === 0 or
			(str_starts_with($siret, '356000000') and array_sum(str_split($siret)) % 5 === 0)
		);

	}

	/**
	 * Les cases dont le détail s'ouvre : celles qu'on calcule, « dont » et totaux compris. Les cases à
	 * renseigner n'ont rien à détailler. Une case qui n'existe que dans l'un des deux plans comptables
	 * en est une.
	 *
	 * @param class-string<FormLib> $formClass
	 */
	public static function isCase(string $code, string $formClass = Form2139_2026Lib::class): bool {

		return (
			in_array($code, array_column(array_merge(self::getAccounts($formClass, TRUE), self::getAccounts($formClass, FALSE)), 0), TRUE) or
			$code === self::ANCILLARY_RESULT or
			array_key_exists($code, self::getParts($formClass, TRUE) + self::getParts($formClass, FALSE)) or
			array_key_exists($code, $formClass::TOTALS)
		);

	}

	/**
	 * Les écarts de R19, dans l'ordre où ils s'affichent, sans rien corriger. Un tableau vide ou un
	 * zéro pour un écart absent.
	 *
	 * - `sales` : les ventes restées en 701 et les rabais restés en 709, nets, arrondis comme une case ;
	 * - `balance` : l'actif net et le passif quand ils diffèrent, si l'écart ne vient que des
	 *   arrondis, c'est-à-dire s'ils sont égaux au centime, et sinon les comptes hors de toute case
	 *   avec leur solde ;
	 * - `unclassified` : les comptes hors de toute case, sauf ceux qu'un contrôle bloquant nomme à part,
	 *   dont `balance` quand il les porte : un écart ne se dit qu'une fois, et seul un bilan équilibré
	 *   laisse ces comptes à l'alerte, par exemple deux soldes opposés ;
	 * - `bondPremium` : les comptes 169 qui portent un solde (Y3) ;
	 * - `corporateTax` : les comptes d'impôt sur les bénéfices qui portent un solde (Y20) ;
	 * - `bare` : les comptes non subdivisés rangés sans que leur nature se lise, vers leur case (Y3) ;
	 * - `chargeTransfer` : les comptes de transferts de charges qui portent un solde, vers leur case (K11) ;
	 * - `liaison` : les comptes de liaison qui portent un solde (Y3) ;
	 * - `register` : les classes d'immobilisation où le registre et les écritures diffèrent, la
	 *   somme de ces écarts (AssetLib::getBrutDiscrepancies()), et si le registre ne porte rien sur
	 *   aucune d'elles : l'écart est alors le brut entier, pas une différence entre deux montants,
	 *   et l'onglet du registre qui les montre.
	 *
	 * @param class-string<FormLib> $formClass
	 */
	public static function getGaps(array $taxReturn, array $assetDiscrepancies, string $formClass = Form2139_2026Lib::class): array {

		$assets = $taxReturn['net'][$formClass::TOTAL_ASSETS];
		$liabilities = $taxReturn['cases'][$formClass::TOTAL_LIABILITIES];

		$unclassified = $taxReturn['unclassified'];

		$bondPremium = array_filter($unclassified, fn($accountLabel) => self::startsWith((string)$accountLabel, self::BOND_PREMIUM), ARRAY_FILTER_USE_KEY);
		$corporateTax = array_filter($unclassified, fn($accountLabel) => self::startsWith((string)$accountLabel, $formClass::CORPORATE_TAX), ARRAY_FILTER_USE_KEY);

		$bare = [];
		$chargeTransfer = [];
		$liaison = [];

		foreach($taxReturn['accounts'] as $case => $accounts) {

			// Une clé numérique (132 de la 2033) devient un entier, que la comparaison stricte refuserait
			$case = (string)$case;

			foreach($accounts as $accountLabel => $balance) {

				$accountLabel = (string)$accountLabel;

				if(($formClass::BARE[self::getBare($accountLabel)] ?? NULL) === $case) {
					$bare[$accountLabel] = $case;
				}

				if(self::startsWith($accountLabel, self::CHARGE_TRANSFER)) {
					$chargeTransfer[$accountLabel] = $case;
				}

				if(
					$case === $formClass::LIAISON_CASE and
					self::startsWith($accountLabel, self::LIAISON)
				) {
					$liaison[$accountLabel] = $balance;
				}

			}

		}

		$gaps = [
			'sales' => ($formClass::UNVENTILATED_SALES === NULL) ? 0 : $taxReturn['cases'][$formClass::UNVENTILATED_SALES],
			'balance' => [],
			'unclassified' => array_diff_key($unclassified, $bondPremium, $corporateTax),
			'bondPremium' => $bondPremium,
			'corporateTax' => $corporateTax,
			'bare' => $bare,
			'chargeTransfer' => $chargeTransfer,
			'liaison' => $liaison,
			'register' => [],
		];

		if($assets !== $liabilities) {

			$amounts = $taxReturn['amounts'];

			$isRounding = (round($amounts[$formClass::TOTAL_ASSETS] - $amounts[$formClass::DEPRECIATIONS[$formClass::TOTAL_ASSETS]] - $amounts[$formClass::TOTAL_LIABILITIES], 2) === 0.0);

			$gaps['balance'] = [
				'assets' => $assets,
				'liabilities' => $liabilities,
				'difference' => abs($assets - $liabilities),
				'isRounding' => $isRounding,
				'accounts' => $isRounding ? [] : $gaps['unclassified'],
			];

			if($isRounding === FALSE) {
				$gaps['unclassified'] = [];
			}

		}

		if($assetDiscrepancies !== []) {

			$classes = array_map(strval(...), array_keys($assetDiscrepancies));
			sort($classes, SORT_STRING);

			$gaps['register'] = [
				'classes' => $classes,
				'amount' => round(array_sum(array_map(fn($discrepancy) => abs($discrepancy['gap']), $assetDiscrepancies)), 2),
				'isEmpty' => (round(array_sum(array_map(fn($discrepancy) => abs($discrepancy['register']), $assetDiscrepancies)), 2) === 0.0),
				// Le registre range les immobilisations en cours sur leur propre onglet.
				'tab' => array_all($classes, fn($class) => \asset\AssetLib::isInProgress($class)) ? 'inProgress' : 'asset',
			];

		}

		return $gaps;

	}

	/**
	 * L'adresse du cadre A, sur une ligne : le formulaire la recopie sur une ligne, et une adresse corrigée se saisit dans
	 * un champ d'une ligne.
	 */
	private static function getAddressText(\structure\Structure $eStructure): ?string {
		return $eStructure->hasLegalAddress() ? str_replace("\n", ', ', $eStructure->getLegalAddress('text')) : NULL;
	}

	/**
	 * L'ancienne adresse en cas de changement, que la 2065 et la 2143 demandent au cadre A à côté de l'adresse du jour :
	 * l'adresse figée à la clôture de l'exercice précédent, quand la personne qui déclare est la structure du jour, que cet
	 * exercice a été tenu sous le même SIREN et que l'une des parties de l'adresse a changé depuis. `oldAddress` est le
	 * texte de la case, `oldAddressParts` ce que l'EDI découpe.
	 *
	 * L'exercice précédent vient de l'appelant, qui le lit déjà pour la 2033.
	 *
	 * OTF ne connaît une adresse passée que figée à une clôture : un déménagement pendant l'exercice précédent, ou avant
	 * que l'identité se fige à la clôture, ne se voit pas.
	 *
	 * @return array{oldAddress: string|null, oldAddressParts: array|null}
	 */
	public static function getOldAddress(\structure\Structure $eStructure, \structure\Structure $eStructureDeclarant, \financialYear\FinancialYear $eFinancialYearPrevious): array {

		$none = ['oldAddress' => NULL, 'oldAddressParts' => NULL];

		if($eStructureDeclarant !== $eStructure or $eStructure->hasLegalAddress() === FALSE) {
			return $none;
		}

		if(
			$eFinancialYearPrevious->empty() or
			$eFinancialYearPrevious['legalCity'] === NULL or
			\financialYear\FinancialYearLib::isSamePerson($eStructure, $eFinancialYearPrevious) === FALSE
		) {
			return $none;
		}

		$parts = ['legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity'];

		$isChanged = array_any($parts, fn(string $property) => $eFinancialYearPrevious[$property] !== $eStructure[$property]);

		if($isChanged === FALSE) {
			return $none;
		}

		$eStructurePrevious = \financialYear\FinancialYearLib::getIdentity($eStructure, $eFinancialYearPrevious);

		// L'EDI ne découpe que l'adresse d'un siège en France : l'AK est facultatif, une ancienne adresse à l'étranger
		// reste dans la case du formulaire sans partir
		$isFrance = ($eFinancialYearPrevious['legalCountry']->empty() or $eFinancialYearPrevious['legalCountry']->isFrance());

		return [
			'oldAddress' => self::getAddressText($eStructurePrevious),
			'oldAddressParts' => $isFrance ? [
				'street1' => $eFinancialYearPrevious['legalStreet1'],
				'street2' => $eFinancialYearPrevious['legalStreet2'],
				'postcode' => $eFinancialYearPrevious['legalPostcode'],
				'city' => $eFinancialYearPrevious['legalCity'],
			] : NULL,
		];

	}

	/**
	 * Tout ce que calcule la liasse d'un exercice à l'impôt sur le revenu, pour la page comme pour la
	 * carte de la synthèse, qui en annonce les contrôles bloquants.
	 *
	 * @param bool $hasVat L'assujettissement à la TVA au début de l'exercice, qui choisit la colonne du cadre D (R33)
	 * @param array $ancillary Ce que la liasse fait de l'activité annexe (getAncillary())
	 */
	public static function getData(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, bool $hasVat, array $ancillary): array {

		$eStructureDeclarant = \financialYear\FinancialYearLib::getDeclarant($eStructure, $eFinancialYear);
		$balances = self::getBalances($eFinancialYear);
		$thirdPartyBalances = self::getThirdPartyBalances($eFinancialYear, $balances);
		$movements = self::getMovements($eFinancialYear);
		$cAsset = \asset\AssetLib::getAssetsByFinancialYear($eFinancialYear);
		$amortizations = \asset\AmortizationLib::getByAssets($cAsset, $eFinancialYear);
		$grantsLeft = TaxSystemChangeLib::getGrantsLeft($eFinancialYear);

		$taxReturn = self::compute($balances, $hasVat, $ancillary['balances'], Form2139_2026Lib::class, thirdPartyBalances: $thirdPartyBalances);

		$fixedAssets = FixedAssetLib::computeFixedAssets($balances, $movements, $hasVat);
		$disposals = FixedAssetLib::getDisposals($eFinancialYear, $amortizations);

		$provisions = ProvisionLib::computeProvisions($movements);
		$excess = ProvisionLib::computeExcess($eFinancialYear, $amortizations);

		$dotationCharge = array_sum(array_filter(
			$balances,
			fn($accountLabel) => str_starts_with((string)$accountLabel, FixedAssetLib::DOTATION_ACCOUNT),
			ARRAY_FILTER_USE_KEY
		));

		return self::refreshEntries($eFinancialYear, [
			'isEmpty' => ($balances === []),
			'hasVat' => $hasVat,
			'identity' => [
				'name' => $eStructureDeclarant['legalName'] ?? $eStructureDeclarant['name'],
				// Le cadre A se recopie sur une ligne du formulaire, et une adresse corrigée se saisit dans un champ d'une ligne
				'address' => self::getAddressText($eStructureDeclarant),
				'siret' => $eStructureDeclarant['siret'],
				'startDate' => $eFinancialYear['startDate'],
				'endDate' => $eFinancialYear['endDate'],
			],
			'balances' => $balances,
			'ancillary' => $ancillary,
			'taxReturn' => $taxReturn,
			'fixedAssets' => $fixedAssets,
			'disposals' => $disposals,
			'disposalTotals' => FixedAssetLib::getDisposalTotals($disposals),
			'excessReintegration' => FixedAssetLib::getExcessReintegration($amortizations, $eFinancialYear, $disposals),
			'nonDeductibleDepreciation' => self::getNonDeductibleDepreciation($eFinancialYear),
			// L9c : l'exonération ne dépend d'aucune saisie, refreshEntries() la reprend telle quelle
			'exemption' => ($disposals === []) ? [] : ExemptionLib::applyAmounts(ExemptionLib::getSmallBusiness($eStructure, $eFinancialYear), $disposals),
			'provisions' => $provisions,
			'excess' => $excess,
			'collectedVat' => VatLib::getByFinancialYear($eStructure, $eFinancialYear, $hasVat),
			'operatorDebit' => $eFinancialYear->isIndividual() ? OperatorDebitLib::getByFinancialYear($eFinancialYear) : NULL,
			'entryReceivables' => TaxSystemChangeLib::getReceivables($eFinancialYear),
			'microGrants' => TaxSystemChangeLib::getGrants($eFinancialYear),
			'grantsLeft' => $grantsLeft,
			'cAssociate' => AssociateLib::getByFinancialYear($eFinancialYear),
			'cSubsidiary' => SubsidiaryLib::getByFinancialYear($eFinancialYear),
			'gaps' => self::getGaps($taxReturn, \asset\AssetLib::getBrutDiscrepancies($eFinancialYear, $cAsset), Form2139_2026Lib::class)
				+ FixedAssetLib::getGaps($fixedAssets, $disposals, round($dotationCharge, 2))
				+ ProvisionLib::getGaps($provisions, $excess)
				+ ['cropAdvances' => self::getCropAdvancesGap($eFinancialYear)]
				+ ['titleProvisions' => self::getTitleProvisionGap($eFinancialYear, $balances, $amortizations)]
				+ self::getGrantsLeftGaps($eFinancialYear, $balances, $grantsLeft),
		]);

	}

	/**
	 * La part non déductible des dotations aux dépréciations d'immobilisations de l'exercice et celle de leurs reprises
	 * (`\asset\DepreciationLib::getNonDeductibleMovements()`), arrondies à l'euro comme une case, NULL quand il n'y en a
	 * pas, pour que la ligne qui les porte ne s'affiche pas. La 2139, la 2033 et la 2143 les lisent ici.
	 *
	 * @return array{dotation: ?int, recovery: ?int}
	 */
	public static function getNonDeductibleDepreciation(\financialYear\FinancialYear $eFinancialYear): array {

		return array_map(
			fn(float $amount) => ($amount > 0.0) ? (int)round($amount) : NULL,
			\asset\DepreciationLib::getNonDeductibleMovements($eFinancialYear)
		);

	}

	/**
	 * Ce que la ligne des subventions non encore rapportées (TaxSystemChangeLib::getGrantsLeft()) fait signaler sur le
	 * dernier exercice au réel avant le micro-BA, à la 2139 comme à la 2143 :
	 * - `grantsAccounts` : le non rapporté des fiches et le solde net des comptes 13, 139 compris, qui diffèrent de plus
	 *   d'un euro. La ligne suit les fiches, et les comptes disent ce qu'elles ne portent pas ;
	 * - `depLeft` : les déductions pour épargne de précaution non encore reprises se rapportent au même résultat
	 *   (BOI-BA-BASE-30-45-30 § 60). Ouvretaferme ne connaît pas leur stock, le rappel vaut sur tout dernier exercice.
	 */
	public static function getGrantsLeftGaps(\financialYear\FinancialYear $eFinancialYear, array $balances, ?array $grantsLeft): array {

		if($grantsLeft === NULL) {
			return ['grantsAccounts' => [], 'depLeft' => FALSE];
		}

		// La balance rend un solde créditeur en négatif
		$accounts = -round(array_sum(array_filter(
			$balances,
			fn($accountLabel) => str_starts_with((string)$accountLabel, \account\AccountSetting::GRANT_ASSET_CLASS),
			ARRAY_FILTER_USE_KEY
		)), 2);

		$difference = round($accounts - $grantsLeft['total'], 2);

		return [
			'grantsAccounts' => (abs($difference) > 1.0) ? [
				'grants' => $grantsLeft['total'],
				'accounts' => $accounts,
				'difference' => $difference,
				'isEmpty' => ($grantsLeft['grants'] === []),
				'date' => $eFinancialYear['endDate'],
			] : [],
			'depLeft' => TRUE,
		];

	}

	/**
	 * Le montant de la ligne des subventions non encore rapportées, NULL quand il n'y a rien à dire. Une ligne à 0 reste
	 * quand le calcul est signalé, ou quand les comptes 13 portent ce que les fiches ne portent pas : c'est elle qui mène
	 * au détail et qu'on corrige.
	 */
	private static function getGrantsLeftAmount(?array $grantsLeft, array $gap): ?int {

		if(
			$grantsLeft === NULL or
			($grantsLeft['amount'] === 0 and $grantsLeft['isUnknown'] === FALSE and $gap === [])
		) {
			return NULL;
		}

		return $grantsLeft['amount'];

	}

	/**
	 * Ce que l'origine de la ligne des subventions non encore rapportées dit du calcul, sans les fiches, que la photo du
	 * dépôt ne garde pas (\taxReturn\DepositLib).
	 */
	private static function getGrantsLeftOrigin(?array $grantsLeft, array $gap): array {

		return TaxSystemChangeLib::getOrigin($grantsLeft) + [
			'isEmpty' => ($grantsLeft !== NULL and $grantsLeft['grants'] === []),
			'hasGap' => ($gap !== []),
		];

	}

	/**
	 * Les provisions sur titres du registre confrontées aux comptes 6866 et 7866 de l'exercice (FixedAssetLib::getProvisionGap()),
	 * à la 2139 comme à la 2149.
	 */
	private static function getTitleProvisionGap(\financialYear\FinancialYear $eFinancialYear, array $balances, array $amortizations): array {

		$financialCharge = array_sum(array_filter(
			$balances,
			fn($accountLabel) => str_starts_with((string)$accountLabel, \account\AccountSetting::DOTATION_FINANCIAL_ON_ASSET_DEPRECIATION),
			ARRAY_FILTER_USE_KEY
		));

		// La balance rend un solde créditeur en négatif
		$financialProduct = -array_sum(array_filter(
			$balances,
			fn($accountLabel) => str_starts_with((string)$accountLabel, \account\AccountSetting::RECOVERY_FINANCIAL_ON_ASSET_DEPRECIATION),
			ARRAY_FILTER_USE_KEY
		));

		return FixedAssetLib::getProvisionGap($eFinancialYear, $amortizations, round($financialCharge, 2), round($financialProduct, 2));

	}

	/**
	 * Recalcule ce que les saisies de l'exercice font varier, et seulement cela : la section B, les
	 * cases à renseigner et les deux écarts qui en viennent (R78). Balances, mouvements et
	 * amortissements ne dépendent d'aucune saisie : l'enregistrement d'une case les reprend de la
	 * lecture faite avant d'écrire, au lieu de relire l'exercice entier.
	 */
	public static function refreshEntries(\financialYear\FinancialYear $eFinancialYear, array $data): array {

		$saved = EntryLib::getByFinancialYear($eFinancialYear);

		// La section B et la déclaration portent le résultat de l'activité agricole, le bilan celui de toute la structure
		$balancesAgricultural = self::withoutAncillary($data['balances'], $data['ancillary']['balances']);

		$data['result'] = ResultLib::compute(
			$data['taxReturn']['cases'],
			$balancesAgricultural,
			($eFinancialYear['legalCategory'] === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL),
			$data['disposalTotals'],
			FixedAssetLib::countUnclassifiedWithoutAsset($data['disposals']) > 0,
			$data['collectedVat']['value'],
			$saved['entries'],
			$saved['lines'],
			$data['isEmpty'],
			$data['hasVat'],
			($data['operatorDebit'] === NULL) ? NULL : OperatorDebitLib::getLineAmount($data['operatorDebit']),
			DeclarationLib::getShortExempt($data['exemption'], $saved['entries']),
			TaxSystemChangeLib::getLineAmount($data['entryReceivables']),
			TaxSystemChangeLib::getLineAmount($data['microGrants']),
			self::getGrantsLeftAmount($data['grantsLeft'], $data['gaps']['grantsAccounts']),
			$data['excessReintegration'],
			$data['nonDeductibleDepreciation']
		);

		$data['result']['operatorDebit'] = self::getOperatorDebitOrigin($data['operatorDebit']);
		$data['result']['entryReceivables'] = TaxSystemChangeLib::getOrigin($data['entryReceivables']);
		$data['result']['microGrants'] = TaxSystemChangeLib::getOrigin($data['microGrants']);
		$data['result']['excessReintegration'] = $data['excessReintegration'];
		$data['result']['grantsLeft'] = self::getGrantsLeftOrigin($data['grantsLeft'], $data['gaps']['grantsAccounts']);

		$data['provisions'] = ProvisionLib::withCows($data['provisions'], EntryLib::getCows($eFinancialYear));

		$data['gaps'] = ProvisionLib::getCowsGaps($data['provisions'], ProvisionLib::getCowsCeiling(
			$eFinancialYear['legalCategory'],
			$data['cAssociate']->find(fn($eAssociate) => $eAssociate['type'] === Associate::NATURAL)->count()
		), $eFinancialYear['endDate']) + $data['gaps'];

		// Ce qui compose GA ou l'empêche d'être pré-calculée, que la ligne dit sous la case (R75)
		$data['result']['collectedVat'] = $data['collectedVat'];

		$data['toFill'] = ResultLib::getEntries(Form2139_2026Lib::TO_FILL, $saved['entries'])
			+ ResultLib::getPrecomputedEntries(self::getPrecomputed($data['balances'], $eFinancialYear->isCompany()), $saved['entries']);

		// R94 : seule une société ou un groupement répartit son résultat entre ses associés. Ceux d'une
		// entreprise individuelle restent enregistrés, sans compter, pour revenir si la forme revient.
		$isCompany = $eFinancialYear->isCompany();

		$data['declaration'] = DeclarationLib::compute(
			$data['identity'],
			$data['result'],
			$balancesAgricultural,
			$data['disposalTotals'],
			$data['exemption'],
			FixedAssetLib::countUnclassifiedWithoutAsset($data['disposals']),
			$saved['entries'],
			$isCompany ? (int)array_sum($data['cAssociate']->getColumn('youngFarmerAllowance')) : NULL
		);

		$data['declaration']['isCompany'] = $isCompany;

		$data['shares'] = ShareLib::compute(
			$isCompany ? $data['cAssociate'] : new \Collection(),
			$data['result'],
			ShareLib::getBases2139($data['declaration']),
			$saved['shares'],
			($eFinancialYear['legalCategory'] === \structure\StructureSetting::CATEGORIE_GAEC) ? $eFinancialYear['associates'] : NULL
		);

		// R103 : la 2139-C suit les associés du cadre F, et disparaît avec lui pour une entreprise individuelle
		$data['capital'] = ShareLib::getCapital($isCompany ? $data['cAssociate'] : new \Collection());

		$data['gaps']['totals'] = $data['result']['gaps']['totals'];

		// Une case à renseigner ou pré-calculée de la 2139-A vaut ce qui y est saisi, comme à l'affichage
		$values = array_replace($data['taxReturn']['cases'], array_map(fn($case) => $case['value'], $data['toFill']));

		// Y17 : une entreprise individuelle n'a pas de capital versé, FX n'est ni calculée ni saisie
		$partLines = $isCompany ? Form2139_2026Lib::PART_LINES : array_diff_key(Form2139_2026Lib::PART_LINES, [self::PAID_CAPITAL => TRUE]);

		$data['gaps']['parts'] = ResultLib::getPartsGaps($partLines, $values) + $data['result']['gaps']['parts'];
		$data['gaps']['compensationCredit'] = $data['result']['gaps']['compensationCredit'];
		$data['gaps']['replacementIncome'] = $data['result']['gaps']['replacementIncome'];
		// Y5 : la 2139 ne se remplit que depuis le plan comptable agricole
		$data['gaps']['penalties'] = ResultLib::getPenalties($balancesAgricultural, TRUE);
		$data['gaps']['areas'] = $data['result']['gaps']['areas'];
		$data['gaps']['declarationTotals'] = $data['declaration']['gaps']['totals'];
		$data['gaps']['dep'] = $data['declaration']['gaps']['dep'];
		$data['gaps']['depCeiling'] = DeclarationLib::getDepCeilingGap(
			(int)$data['declaration']['cases'][DeclarationLib::DEP]['value'],
			DeclarationLib::getDepBound($data['declaration'], $data['result'], $isCompany === FALSE),
			$eFinancialYear
		);
		$data['gaps']['youngFarmer'] = $data['declaration']['gaps']['youngFarmer'];
		$data['gaps']['youngFarmerAncillary'] = DeclarationLib::getYoungFarmerAncillaryGap($data['ancillary']['state'], (int)$data['declaration']['cases'][DeclarationLib::YOUNG_FARMER]['value']);
		$data['gaps']['generalExpenses'] = $isCompany ? [] : DeclarationLib::getGeneralExpensesGaps($data['declaration']);
		$data['gaps']['travelExpenses'] = $isCompany ? [] : DeclarationLib::getTravelExpensesGap($data['declaration']);

		foreach(['result', 'profitShare', 'capitalShare', 'compensation', 'interest', 'youngFarmerExcess', 'gaec'] as $gap) {
			$data['gaps']['shares'.ucfirst($gap)] = $data['shares']['gaps'][$gap];
		}

		// Les calculs changés de la section B, de la page 1 puis du cadre F, dans l'ordre du formulaire (R68)
		// Le cadre G d'une société n'est pas affiché : ses saisies restent pour le jour où la forme reviendrait (CL-136), sans rien signaler
		$declarationChanged = $isCompany ?
			array_values(array_filter($data['declaration']['gaps']['changed'], fn($changed) => array_key_exists($changed['code'], DeclarationLib::GENERAL_EXPENSES) === FALSE)) :
			$data['declaration']['gaps']['changed'];

		$toFillChanged = [];

		foreach($data['toFill'] as $code => $case) {
			if($case['changed'] !== NULL) {
				$toFillChanged[] = ['code' => $code, 'key' => NULL, 'value' => $case['value'], 'associate' => new Associate()] + $case['changed'];
			}
		}

		$data['changed'] = array_merge($toFillChanged, $data['result']['gaps']['changed'], $declarationChanged, $data['shares']['gaps']['changed']);

		$receipts = CreditLib::getReceipts($data['taxReturn']['cases'], Form2139_2026Lib::class);
		CreditLib::keepReceipts($eFinancialYear, $receipts);

		$data['credit'] = self::getCredit($eFinancialYear, $saved['entries'], $data['cAssociate'], $receipts, EntryLib::getCreditHistory($eFinancialYear));

		// Une saisie change les cases à renseigner et les calculs changés, donc les contrôles aussi
		$data['controls'] = ControlLib::get($eFinancialYear, $data);
		$data['isToFillOpen'] = ControlLib::isToFillOpen($data['controls']);

		return $data;

	}

	/**
	 * La 2079-BIO et la 2069-RCI d'une liasse à l'impôt sur le revenu, d'après les saisies de l'exercice : le nombre
	 * d'associés d'un GAEC multiplie les montants, et le crédit d'une société se répartit entre ses associés.
	 *
	 * @param ?int $receipts Les recettes agricoles de la liasse (CreditLib::getReceipts()), NULL quand elles ne sont pas connues
	 * @param array $history Les autres exercices de la structure (EntryLib::getCreditHistory())
	 */
	public static function getCredit(\financialYear\FinancialYear $eFinancialYear, array $entries, \Collection $cAssociate, ?int $receipts, array $history): array {

		$eFinancialYear->expects(['startDate', 'endDate', 'legalCategory', 'associates']);

		return CreditLib::compute(
			$entries,
			$eFinancialYear->isGaec(),
			$eFinancialYear['associates'],
			$eFinancialYear->isCompany() ? $cAssociate : new \Collection(),
			CreditLib::getPeriod($eFinancialYear['startDate'], $eFinancialYear['endDate']),
			$receipts,
			$history
		);

	}

	/**
	 * Les acomptes d'impôt sur les sociétés versés pendant l'exercice : les débits du compte de l'État
	 * (CorporateTaxLib::STATE_ACCOUNT), hors à-nouveaux, d'une pièce qui mouvemente aussi la trésorerie, moins la dette
	 * d'impôt de l'exercice précédent que porte son solde créditeur d'ouverture, réglée dans l'exercice par ces mêmes
	 * débits. Un crédit d'impôt imputé au débit du compte de l'État n'a pas de contrepartie en trésorerie et n'est pas
	 * un versement. Une ligne sans pièce n'a pas de contrepartie lisible, et ne compte pas, à l'inverse de
	 * getAcquired() : un versement qu'on ne prouve pas se saisit, la case restant remplaçable. Le plancher à zéro vient
	 * d'un solde du précédent qui excède les versements, réglé en partie ou par une autre voie : aucun acompte n'a
	 * alors été versé.
	 *
	 * La lecture suppose l'impôt passé en charge au compte de l'État à chaque clôture : sans cette écriture, le
	 * solde de l'exercice précédent réglé dans l'exercice compte comme un acompte, et un excédent précédent imputé sur
	 * un acompte, sans mouvement de trésorerie, n'y compte pas. La case remplaçable reprend ces deux écarts.
	 */
	public static function getCorporateTaxPaid(\financialYear\FinancialYear $eFinancialYear): int {

		$mOperationCash = new \journal\OperationModel()
			->select(['hash'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereAccountLabel('LIKE', \account\AccountSetting::FINANCIAL_GENERAL_CLASS.'%');

		$debits = \journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereType(\journal\Operation::DEBIT)
			->whereAccountLabel('LIKE', CorporateTaxLib::STATE_ACCOUNT.'%')
			->whereHash('IN', $mOperationCash->getSql())
			->getValue(new \Sql('COALESCE(SUM(amount), 0)', 'float'));

		$opening = \journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->whereAccountLabel('LIKE', CorporateTaxLib::STATE_ACCOUNT.'%')
			->getValue(new \Sql('COALESCE(SUM(IF(type = "'.\journal\Operation::CREDIT.'", amount, -amount)), 0)', 'float'));

		return (int)round(max($debits - max($opening, 0.0), 0.0));

	}

	/**
	 * Tout ce que calcule la liasse 2033 d'un exercice à l'impôt sur les sociétés, tableaux 2033-A à 2033-G. La
	 * 2033 porte toute la comptabilité, activité annexe comprise : celle qui fait passer la structure à l'impôt sur
	 * les sociétés y fait passer aussi l'activité agricole (D1, BOI-BA-CHAMP-10-40 § 460).
	 *
	 * @param bool $hasVat L'assujettissement à la TVA au début de l'exercice, que la porte demande comme à la 2139
	 */
	public static function getData2033(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, bool $hasVat): array {

		$eStructureDeclarant = \financialYear\FinancialYearLib::getDeclarant($eStructure, $eFinancialYear);
		$formClass = self::getFormClass(self::FORM_2065_2033);

		$balances = self::getBalances($eFinancialYear);
		$thirdPartyBalances = self::getThirdPartyBalances($eFinancialYear, $balances);
		$cAsset = \asset\AssetLib::getAssetsByFinancialYear($eFinancialYear);
		$amortizations = \asset\AmortizationLib::getByAssets($cAsset, $eFinancialYear);

		$taxReturn = self::compute($balances, $hasVat, [], $formClass, $eFinancialYear->isAgriculturalPlan(), thirdPartyBalances: $thirdPartyBalances);

		$movements = self::getMovements($eFinancialYear);
		$amortizationMovements = self::getAmortizationMovements($eFinancialYear);

		$provisions = ProvisionLib::computeProvisions($movements);
		$excess = ProvisionLib::computeExcess($eFinancialYear, $amortizations, Form2033_2026Lib::CATEGORIES);

		$disposals = FixedAssetLib::getDisposals($eFinancialYear, $amortizations);

		$fixedAssets = [
			'assets' => FixedAsset2033Lib::computeAssets($movements),
			'amortizations' => FixedAsset2033Lib::computeAmortizations($movements, $amortizationMovements),
			'disposals' => FixedAsset2033Lib::computeDisposals($disposals),
		];

		$taxReturn['cases'][Form2033_2026Lib::ACQUIRED] = (int)round(self::getAcquired($eFinancialYear));
		$taxReturn['cases'][Form2033_2026Lib::DISPOSED] = $fixedAssets['disposals']['cases'][Form2033_2026Lib::DISPOSAL_TOTALS['price']];

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);
		$photoPrevious = $eFinancialYearPrevious->empty() ? NULL : DepositLib::getCurrentPhoto($eFinancialYearPrevious, self::FORM_2065_2033);

		$cAssociate = AssociateLib::getByFinancialYear($eFinancialYear);
		$cSubsidiary = SubsidiaryLib::getByFinancialYear($eFinancialYear);

		// Une activité annexe au-delà des seuils de l'article 75 du CGI fait passer l'exercice à l'IS sans que son
		// impôt choisi le dise : un exercice qui peut en porter une n'est pas sûrement à l'IR, et annoncer qu'aucun
		// premier acompte n'est dû à une société qui en doit un serait faux
		$isPreviousIncomeTax = (
			$eFinancialYearPrevious->notEmpty() and
			$eFinancialYearPrevious->isCorporateTax() === FALSE and
			$eFinancialYearPrevious->acceptAncillaryResult() === FALSE
		);

		return self::refreshEntries2033($eFinancialYear, [
			'isEmpty' => ($balances === []),
			'hasVat' => $hasVat,
			'identity' => [
				'name' => $eStructureDeclarant['legalName'] ?? $eStructureDeclarant['name'],
				'address' => self::getAddressText($eStructureDeclarant),
				'email' => $eStructureDeclarant['legalEmail'],
				'siret' => $eStructureDeclarant['siret'],
				'startDate' => $eFinancialYear['startDate'],
				'endDate' => $eFinancialYear['endDate'],
			] + self::getOldAddress($eStructure, $eStructureDeclarant, $eFinancialYearPrevious),
			'legalCategory' => $eFinancialYear['legalCategory'],
			'balances' => $balances,
			'taxReturn' => $taxReturn,
			'provisions' => $provisions,
			'excess' => $excess,
			'fixedAssets2033' => $fixedAssets,
			'excessReintegration' => FixedAssetLib::getExcessReintegration($amortizations, $eFinancialYear, $disposals),
			'nonDeductibleDepreciation' => self::getNonDeductibleDepreciation($eFinancialYear),
			'deficitPrevious' => ($photoPrevious === NULL) ? NULL : $photoPrevious['taxReturnData']['taxReturn']['cases'][Form2033_2026Lib::DEFICIT_REMAINING],
			// Les entreprises individuelles n'ont à servir ni le 2033-F ni le 2033-G (notice 2033 de 2026)
			'isCompany' => $eFinancialYear->isCompany(),
			'cAssociate' => $cAssociate,
			'capital' => ShareLib::getCapital2033($cAssociate),
			'cSubsidiary' => $cSubsidiary,
			'corporateTaxPaid' => self::getCorporateTaxPaid($eFinancialYear),
			'corporateTaxPrevious' => ($photoPrevious === NULL or $photoPrevious['taxReturnData']['corporateTax'] === NULL) ? NULL : $photoPrevious['taxReturnData']['corporateTax']['annual'],
			'isPreviousIncomeTax' => $isPreviousIncomeTax,
			'financialYearPrevious' => $eFinancialYearPrevious->empty() ? NULL : $eFinancialYearPrevious->extracts(['startDate', 'endDate']),
			'collectedVat' => VatLib::getByFinancialYear($eStructure, $eFinancialYear, $hasVat),
			'gaps' => self::getGaps($taxReturn, \asset\AssetLib::getBrutDiscrepancies($eFinancialYear, $cAsset), $formClass)
				+ ['excess' => ProvisionLib::getGaps($provisions, $excess)['excess']]
				+ ['amortizationUnmatched' => FixedAsset2033Lib::getAmortizationGaps($fixedAssets['amortizations'])]
				+ FixedAsset2033Lib::getGaps($disposals)
				+ ['subsidiaryMissing' => SubsidiaryLib::getMissingGap($balances, $cSubsidiary)]
				+ ShareLib::getSumGaps2033($eFinancialYear->isCompany(), $cAssociate),
		]);

	}

	/**
	 * Recalcule ce que les saisies de la 2033 font varier : ses cases à renseigner, les « dont » qui dépassent leur
	 * ligne et les contrôles, comme refreshEntries() pour la 2139.
	 */
	public static function refreshEntries2033(\financialYear\FinancialYear $eFinancialYear, array $data): array {

		$formClass = self::getFormClass(self::FORM_2065_2033);

		$saved = EntryLib::getByFinancialYear($eFinancialYear);

		// CL-03 : 982 se pré-calcule depuis la 2033 déposée pour l'exercice précédent, et sort alors des cases à
		// renseigner, le `+` gardant la clé de gauche
		$deficit = ($data['deficitPrevious'] === NULL) ? [] : [Form2033_2026Lib::DEFICIT_PREVIOUS => $data['deficitPrevious']];

		$data['toFill'] = ResultLib::getEntries(array_diff($formClass::TO_FILL, array_keys($deficit)), $saved['entries'])
			+ ResultLib::getPrecomputedEntries($deficit, $saved['entries'])
			+ ResultLib::getPrecomputedEntries(self::getPrecomputed($data['balances'], $eFinancialYear->isCompany(), $formClass), $saved['entries'])
			+ ResultLib::getPrecomputedEntries(FixedAsset2033Lib::getPrecomputed($data['fixedAssets2033']['disposals'], $data['excessReintegration'], $data['nonDeductibleDepreciation']), $saved['entries'])
			+ [$formClass::COLLECTED_VAT => ResultLib::getCollectedVatEntry($data['collectedVat']['value'], $saved['entries'][$formClass::COLLECTED_VAT] ?? NULL)]
			+ ResultLib::getPrecomputedEntries([CorporateTaxLib::PAID => $data['corporateTaxPaid']], $saved['entries'])
			+ ResultLib::getEntries([CorporateTaxLib::CREDITS], $saved['entries']);

		// Une société sans crédit d'impôt n'a rien à y saisir : une case vide y est juste
		$data['toFill'][CorporateTaxLib::CREDITS]['isToFill'] = FALSE;

		// La note qui dit pourquoi 374 reste à renseigner lit les déclarations de TVA de l'exercice
		$data['toFill'][$formClass::COLLECTED_VAT]['collectedVat'] = $data['collectedVat'];

		$data['lines'] = [
			Result2033Lib::PROVISIONS => Result2033Lib::getLines($data['nonDeductibleDepreciation']['dotation'], $saved['lines'][Result2033Lib::PROVISIONS]),
		];

		// Une case à renseigner vaut ce qui y est saisi, comme à l'affichage
		$values = array_replace($data['taxReturn']['cases'], array_map(fn($case) => $case['value'], $data['toFill']));

		$computed = Result2033Lib::compute($values, $data['lines'][Result2033Lib::PROVISIONS]);

		$data['taxReturn']['cases'] = array_replace($data['taxReturn']['cases'], $computed);
		$values = array_replace($values, $computed);

		$valueAdded = ValueAddedLib::compute($data['balances'], $values);

		$data['taxReturn']['cases'] = array_replace($data['taxReturn']['cases'], $valueAdded);
		$values = array_replace($values, $valueAdded);

		$turnover = ValueAddedLib::getTurnover($data['taxReturn']['cases'], self::getMonths($eFinancialYear));

		$data['valueAdded'] = [
			'turnover' => $turnover,
			'isRequired' => ValueAddedLib::isRequired($turnover),
		];

		$data['corporateTax'] = CorporateTaxLib::compute(
			profit: (int)$values[Form2033_2026Lib::PROFIT],
			startDate: $eFinancialYear['startDate'],
			endDate: $eFinancialYear['endDate'],
			turnover: $turnover,
			isCompany: $eFinancialYear->isCompany(),
			isPaidUp: CorporateTaxLib::isPaidUp($data['balances']),
			cAssociate: $data['cAssociate'],
			paid: (int)$values[CorporateTaxLib::PAID],
			credits: (int)$values[CorporateTaxLib::CREDITS],
			annualPrevious: $data['corporateTaxPrevious'],
			isPreviousIncomeTax: $data['isPreviousIncomeTax'],
			previous: $data['financialYearPrevious']
		);

		$data['form2065'] = Form2065_2026Lib::compute(
			identity: $data['identity'],
			balances: $data['balances'],
			values: array_replace($values, $data['fixedAssets2033']['disposals']['cases']),
			corporateTax: $data['corporateTax'],
			legalCategory: $data['legalCategory'],
			cAssociate: $data['cAssociate'],
			entries: $saved['entries'],
			shares: $saved['shares']
		);

		foreach($formClass::VALUE_ADDED_TO_FILL as $code) {
			$data['toFill'][$code]['isToFill'] = FALSE;
		}

		// Sous le seuil, le 2033-E n'est pas dû : une case vide y est juste, et ses effectifs restent saisissables
		if($data['valueAdded']['isRequired'] === FALSE) {
			foreach($formClass::HEADCOUNTS as $code) {
				$data['toFill'][$code]['isToFill'] = FALSE;
			}
		}

		$data['gaps']['parts'] = ResultLib::getPartsGaps($formClass::PART_LINES, $values, $formClass::COUNTS);
		$data['gaps']['carryBack'] = Result2033Lib::getCarryBackGap((int)$values['356'], $computed['354']);
		$data['gaps']['valueAddedDisposals'] = ValueAddedLib::getDisposalsGap($data['balances'], (int)$values['119']);

		$data['controls'] = ControlLib::getForm2033($eFinancialYear, $data, $formClass);
		$data['isToFillOpen'] = ControlLib::isToFillOpen($data['controls']);

		return $data;

	}

	/**
	 * Le montant de chaque case de la 2033 que la comptabilité fait varier, par code : celles des tableaux, les
	 * cases à renseigner telles que saisies, les cadres I et II du 2033-C, l'impôt sur les sociétés et les montants de
	 * la 2065. Restent dehors les cases qui comptent
	 * sans chiffrer (COUNTS), et les lignes de cession du cadre III, dont les totaux sont comparés. Une case vide
	 * vaut zéro, comme à la 2139 (getCaseValues()).
	 */
	public static function getCaseValues2033(array $taxReturnData): array {

		$cases = array_replace(
			$taxReturnData['taxReturn']['cases'],
			array_map(fn(array $case) => $case['value'], $taxReturnData['toFill']),
			$taxReturnData['fixedAssets2033']['assets']['cases'],
			$taxReturnData['fixedAssets2033']['amortizations']['cases'],
			$taxReturnData['corporateTax']['cases'],
			Form2065_2026Lib::getCaseValues($taxReturnData['form2065'])
		);

		// Le résultat d'une activité annexe déclarée à part n'est pas une case du formulaire, et la 2033 déclare toute la
		// structure
		$cases = array_diff_key($cases, array_flip(Form2033_2026Lib::COUNTS), [self::ANCILLARY_RESULT => TRUE]);

		ksort($cases);

		return array_map(fn($value) => ($value === NULL) ? 0 : (int)round($value), $cases);

	}

	/**
	 * Ce qui a changé entre une 2033 déposée et la même calculée aujourd'hui (R123), dans la forme de getChanges() :
	 * les cases, le net de l'actif, et les lignes des provisions et de l'excédent d'amortissement du 2033-D.
	 */
	public static function getChanges2033(array $taxReturnDataDeposited, array $taxReturnDataToday): array {

		$changes = self::NO_CHANGES;

		$valuesToday = self::getCaseValues2033($taxReturnDataToday);

		foreach(self::getCaseValues2033($taxReturnDataDeposited) as $code => $value) {

			if($valuesToday[$code] !== $value) {
				$changes['cases'][$code] = [
					'deposited' => $value,
					'today' => $valuesToday[$code],
				];
			}

		}

		foreach($taxReturnDataDeposited['taxReturn']['net'] as $gross => $net) {

			if($taxReturnDataToday['taxReturn']['net'][$gross] !== $net) {
				$changes['net'][$gross] = $taxReturnDataToday['taxReturn']['net'][$gross];
			}

		}

		$rowsDeposited = self::getProvisionRowValues($taxReturnDataDeposited);
		$rowsToday = self::getProvisionRowValues($taxReturnDataToday);

		foreach($rowsDeposited as $section => $rows) {
			$changes[$section] = self::getRowChanges($rows, $rowsToday[$section]);
		}

		return $changes;

	}

	/**
	 * Tout ce que calcule la 2143 d'un exercice au réel normal à l'impôt sur le revenu, feuillets 2144 à 2150 et 2152.
	 * L'activité annexe déclarée à part sort de ses balances comme à la 2139, et son résultat revient au passif par
	 * DI. Les cessions d'animaux reproducteurs se lisent sur le registre avant le calcul, qu'elles déplacent (N43-21).
	 *
	 * @param bool $hasVat L'assujettissement à la TVA au début de l'exercice, que la porte demande comme à la 2139
	 * @param array $ancillary Ce que la liasse fait de l'activité annexe (getAncillary())
	 */
	public static function getData2143(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, bool $hasVat, array $ancillary): array {

		$eStructureDeclarant = \financialYear\FinancialYearLib::getDeclarant($eStructure, $eFinancialYear);
		$balances = self::getBalances($eFinancialYear);
		$thirdPartyBalances = self::getThirdPartyBalances($eFinancialYear, $balances);
		$cAsset = \asset\AssetLib::getAssetsByFinancialYear($eFinancialYear);
		$amortizations = \asset\AmortizationLib::getByAssets($cAsset, $eFinancialYear);
		$isAgriculturalPlan = $eFinancialYear->isAgriculturalPlan();
		$hasExceptionalClassesClosed = $eFinancialYear->hasExceptionalClassesClosed();
		$grantsLeft = TaxSystemChangeLib::getGrantsLeft($eFinancialYear);

		$disposals = FixedAssetLib::getDisposals($eFinancialYear, $amortizations);
		$breeding = FixedAsset2143Lib::getBreedingDisposals($disposals);

		$taxReturn = self::compute($balances, $hasVat, $ancillary['balances'], Form2143_2026Lib::class, $isAgriculturalPlan, $hasExceptionalClassesClosed, $breeding['transfers'], $thirdPartyBalances);

		$movements = self::getMovements($eFinancialYear);
		$amortizations2148 = FixedAsset2143Lib::computeAmortizations($movements, self::getAmortizationMovements($eFinancialYear));
		$excess = FixedAsset2143Lib::computeExcess($eFinancialYear, $amortizations);
		$provisionAmounts = Provision2143Lib::getAmounts($movements, self::getExcessChargeBare($eFinancialYear));
		$provisionGaps = ProvisionLib::getGaps($provisionAmounts['provisions'], $excess);
		$debtAmounts = Debt2143Lib::getAmounts($taxReturn['accounts'], $movements, Debt2143Lib::getLoans($eFinancialYear));
		$disposals2152 = FixedAsset2143Lib::computeDisposals($disposals);
		$cAssociate = AssociateLib::getByFinancialYear($eFinancialYear);
		$cSubsidiary = SubsidiaryLib::getByFinancialYear($eFinancialYear);

		return self::refreshEntries2143($eFinancialYear, [
			'isEmpty' => ($balances === []),
			'hasVat' => $hasVat,
			'identity' => [
				'name' => $eStructureDeclarant['legalName'] ?? $eStructureDeclarant['name'],
				'address' => self::getAddressText($eStructureDeclarant),
				'siret' => $eStructureDeclarant['siret'],
				'startDate' => $eFinancialYear['startDate'],
				'endDate' => $eFinancialYear['endDate'],
			] + self::getOldAddress($eStructure, $eStructureDeclarant, \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear)),
			'balances' => $balances,
			'ancillary' => $ancillary,
			'taxReturn' => $taxReturn,
			'assetAmounts' => FixedAsset2143Lib::getAssetAmounts($movements, \asset\AssetLib::getPutInService($eFinancialYear), $isAgriculturalPlan, $hasExceptionalClassesClosed),
			'amortizations' => $amortizations2148,
			'excess' => $excess,
			'loanCosts' => FixedAsset2143Lib::computeLoanCosts($movements),
			'provisionAmounts' => $provisionAmounts,
			'debtAmounts' => $debtAmounts,
			'cowsCeiling' => ProvisionLib::getCowsCeiling(
				$eFinancialYear['legalCategory'],
				$cAssociate->find(fn($eAssociate) => $eAssociate['type'] === Associate::NATURAL)->count()
			),
			'cAssociate' => $cAssociate,
			'cSubsidiary' => $cSubsidiary,
			'disposals' => $disposals2152,
			// La 2151 reprend les plus-values et moins-values nettes de la ligne 22 du 2152, et du registre ce que la 2139
			// réintègre et déduit des cessions
			'disposalTotals' => array_replace(FixedAssetLib::getDisposalTotals($disposals), $disposals2152['net']),
			'excessReintegration' => FixedAssetLib::getExcessReintegration($amortizations, $eFinancialYear, $disposals),
			'nonDeductibleDepreciation' => self::getNonDeductibleDepreciation($eFinancialYear),
			'hasUnclassifiedDisposals' => (FixedAssetLib::countUnclassifiedWithoutAsset($disposals) > 0),
			'exemption' => ($disposals === []) ? [] : ExemptionLib::applyAmounts(ExemptionLib::getSmallBusiness($eStructure, $eFinancialYear), $disposals),
			'operatorDebit' => $eFinancialYear->isIndividual() ? OperatorDebitLib::getByFinancialYear($eFinancialYear) : NULL,
			'entryReceivables' => TaxSystemChangeLib::getReceivables($eFinancialYear),
			'microGrants' => TaxSystemChangeLib::getGrants($eFinancialYear),
			'grantsLeft' => $grantsLeft,
			'collectedVat' => VatLib::getByFinancialYear($eStructure, $eFinancialYear, $hasVat),
			'isAgriculturalPlan' => $isAgriculturalPlan,
			'exceptional' => self::getExceptional2143($taxReturn),
			'gaps' => self::getGaps($taxReturn, \asset\AssetLib::getBrutDiscrepancies($eFinancialYear, $cAsset), Form2143_2026Lib::class)
				+ ['disposals' => FixedAssetLib::getWithoutAssetGap($disposals)]
				+ ['unpriced' => FixedAssetLib::countUnpriced($disposals)]
				+ ['undated' => FixedAssetLib::countUndated($disposals)]
				+ ['breedingPurchases' => array_filter(
					$taxReturn['accounts']['GB'],
					fn($accountLabel) => str_starts_with((string)$accountLabel, Form2143_2026Lib::BREEDING_PURCHASES),
					ARRAY_FILTER_USE_KEY
				)]
				+ ['breedingUnpriced' => $breeding['unpriced']]
				+ ['breedingShort' => self::getTransfersShort($breeding['transfers'], $taxReturn['transfers'])]
				+ ['excess' => $provisionGaps['excess']]
				+ ['priceIncrease' => $provisionGaps['priceIncrease']]
				+ ['amortizationUnmatched' => FixedAsset2143Lib::getAmortizationGaps($amortizations2148)]
				+ ['improvementsAmortized' => $amortizations2148['improvements']]
				+ ['loanExceeds' => $debtAmounts['loanExceeds']]
				+ FixedAssetLib::getDisposalGaps($disposals)
				+ ['cropAdvances' => self::getCropAdvancesGap($eFinancialYear)]
				+ ['titleProvisions' => self::getTitleProvisionGap($eFinancialYear, $balances, $amortizations)]
				+ ['subsidiaryMissing' => SubsidiaryLib::getMissingGap($balances, $cSubsidiary)]
				+ self::getGrantsLeftGaps($eFinancialYear, $balances, $grantsLeft),
		]);

	}

	/**
	 * Les déplacements de N43-21 que la ligne qui cède n'a pas pu porter en entier, avec le prix ou la valeur
	 * comptable du registre et le montant déplacé : une vente du registre dont le 757 n'est pas dans l'exercice, ou un
	 * produit de cession passé ailleurs.
	 *
	 * @return array<string, array{registry: float, moved: float}>
	 */
	private static function getTransfersShort(array $registry, array $moved): array {

		$short = [];

		foreach($registry as $part => $amount) {
			if(round($amount - $moved[$part], 2) > 0.0) {
				$short[$part] = ['registry' => $amount, 'moved' => $moved[$part]];
			}
		}

		return $short;

	}

	/**
	 * Recalcule ce que les saisies de la 2143 font varier : ses cases à renseigner, les « dont » qui dépassent leur
	 * ligne et les contrôles, comme refreshEntries2033() pour la 2033.
	 */
	public static function refreshEntries2143(\financialYear\FinancialYear $eFinancialYear, array $data): array {

		$saved = EntryLib::getByFinancialYear($eFinancialYear);

		$data['toFill'] = ResultLib::getEntries(Form2143_2026Lib::TO_FILL, $saved['entries']);

		foreach(Form2143_2026Lib::OPTIONAL as $code) {
			$data['toFill'][$code]['isToFill'] = FALSE;
		}

		// Un détail écrit se garde dans la colonne texte de sa saisie, que ResultLib::getEntries() ne lit pas
		foreach(Form2143_2026Lib::TEXTS as $code) {
			$data['toFill'][$code]['value'] = $saved['entries'][$code]['text'] ?? NULL;
		}

		$entered = array_map(fn($case) => $case['value'], $data['toFill']);

		// Une case à renseigner vaut ce qui y est saisi, comme à l'affichage
		$values = array_replace($data['taxReturn']['cases'], $entered);

		$data['sales'] = self::getSales2143($data['taxReturn']['cases'], $entered);
		$data['assets'] = FixedAsset2143Lib::computeAssets($data['assetAmounts'], $entered);
		$data['provisions'] = Provision2143Lib::compute($data['provisionAmounts'], $entered);
		$data['debts'] = Debt2143Lib::compute($data['debtAmounts'], $entered);

		$data['gaps']['parts'] = ResultLib::getPartsGaps(Form2143_2026Lib::PART_LINES, $values);
		$data['gaps']['exportExceeds'] = self::getExportExceeds2143($data['sales']);
		$data['gaps']['fixedAssetsExceeds'] = $data['assets']['exceeds'];
		$data['gaps']['fixedAssetsClosing'] = self::getFixedAssetsClosingGaps($data['taxReturn']['cases'], $data['assets']);
		$data['gaps']['amortizationsClosing'] = FixedAsset2143Lib::getAmortizationsClosingGaps($data['amortizations']['rows'], $data['taxReturn']['accounts']);
		$data['gaps']['provisionsExceeds'] = $data['provisions']['exceeds'];
		$cowsGaps = ProvisionLib::getCowsGaps($data['provisions']['provisions'], $data['cowsCeiling'], $eFinancialYear['endDate']);
		$data['gaps']['cowsReduction'] = $cowsGaps['cowsReduction'];
		$data['gaps']['cowsCeiling'] = $cowsGaps['cowsCeiling'];
		$data['gaps']['cowsClosed'] = $cowsGaps['cowsClosed'];
		$data['gaps']['cowsDeduction'] = $cowsGaps['cowsDeduction'];
		$data['gaps']['debtsExceeds'] = $data['debts']['exceeds'];
		$data['gaps']['debtsBeyondGap'] = Debt2143Lib::getBeyondGap($data['debts'], $eFinancialYear['debtBeyondOneYear']);

		// La 2151 reprend le calcul de la section B de la 2139 sur les saisies de la 2143 : le résultat comptable de la
		// 2146 (HO) tient la place de FJ, et les cotisations de l'exploitant (GF) celle de EY
		$section = ResultLib::compute(
			['FJ' => $data['taxReturn']['cases']['HO'], 'EY' => $data['taxReturn']['cases']['GF']],
			self::withoutAncillary($data['balances'], $data['ancillary']['balances']),
			($eFinancialYear['legalCategory'] === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL),
			$data['disposalTotals'],
			$data['hasUnclassifiedDisposals'],
			NULL,
			Result2143Lib::getResultEntries($saved['entries']),
			Result2143Lib::getResultLines($saved['lines']),
			$data['isEmpty'],
			$data['hasVat'],
			($data['operatorDebit'] === NULL) ? NULL : OperatorDebitLib::getLineAmount($data['operatorDebit']),
			($data['exemption'] === []) ? NULL : $data['exemption']['shortExempt'],
			TaxSystemChangeLib::getLineAmount($data['entryReceivables']),
			TaxSystemChangeLib::getLineAmount($data['microGrants']),
			self::getGrantsLeftAmount($data['grantsLeft'], $data['gaps']['grantsAccounts']),
			$data['excessReintegration']
		);

		// Comme à la 2139 (R94), seule une société répartit son résultat, et les associés d'une entreprise individuelle
		// restent enregistrés sans compter
		$isCompany = $eFinancialYear->isCompany();
		$cAssociate = $isCompany ? $data['cAssociate'] : new \Collection();

		$data['result'] = Result2143Lib::compute($section, $saved['entries'], $isCompany ? (int)array_sum($cAssociate->getColumn('youngFarmerAllowance')) : NULL, $data['taxReturn']['cases']['GF'], $data['nonDeductibleDepreciation']);
		$data['result']['operatorDebit'] = self::getOperatorDebitOrigin($data['operatorDebit']);
		$data['result']['entryReceivables'] = TaxSystemChangeLib::getOrigin($data['entryReceivables']);
		$data['result']['microGrants'] = TaxSystemChangeLib::getOrigin($data['microGrants']);
		$data['result']['excessReintegration'] = $data['excessReintegration'];
		$data['result']['grantsLeft'] = self::getGrantsLeftOrigin($data['grantsLeft'], $data['gaps']['grantsAccounts']);

		$data['declaration'] = Declaration2143Lib::compute(
			$data['identity'],
			$data['result'],
			$section,
			self::withoutAncillary($data['balances'], $data['ancillary']['balances']),
			$data['disposalTotals']['short'],
			$saved['entries']
		);

		$data['declaration']['isCompany'] = $isCompany;

		$data['shares'] = ShareLib::compute(
			$cAssociate,
			$section,
			Declaration2143Lib::getShareBases($data['declaration']),
			$saved['shares'],
			($eFinancialYear['legalCategory'] === \structure\StructureSetting::CATEGORIE_GAEC) ? $eFinancialYear['associates'] : NULL
		);

		$data['capital'] = ShareLib::getCapital($cAssociate);

		$data['details'] = Details2143Lib::compute($data['taxReturn'], $data['isAgriculturalPlan'], $section, $data['result']['social'], $data['collectedVat']['value'], $saved['entries']);
		$data['details']['collectedVat'] = $data['collectedVat'];

		$data['gaps'] = array_replace($data['gaps'], $data['result']['gaps'], $data['details']['gaps']);
		$data['gaps']['compensationCredit'] = $section['gaps']['compensationCredit'];
		$data['gaps']['replacementIncome'] = $section['gaps']['replacementIncome'];
		$data['gaps']['penalties'] = ResultLib::getPenalties(self::withoutAncillary($data['balances'], $data['ancillary']['balances']), $data['isAgriculturalPlan']);
		$data['gaps']['youngFarmerAncillary'] = DeclarationLib::getYoungFarmerAncillaryGap($data['ancillary']['state'], (int)$data['declaration']['cases'][Form2143_2026Lib::DECLARATION_YOUNG_FARMER]['value']);
		$data['gaps'] += Declaration2143Lib::getBoundGaps($data['declaration'], $section, $isCompany === FALSE);
		$data['gaps']['depCeiling'] = DeclarationLib::getDepCeilingGap(
			(int)$data['declaration']['cases'][Form2143_2026Lib::DECLARATION_DEP]['value'],
			Declaration2143Lib::getDepBound($data['declaration'], $section, $isCompany === FALSE),
			$eFinancialYear
		);

		$declarationGaps = Declaration2143Lib::getFrameGaps($data['declaration'], $isCompany);

		$data['gaps']['declarationTotals'] = $data['declaration']['gaps']['totals'];
		$data['gaps']['declarationParts'] = $data['declaration']['gaps']['parts'];
		$data['gaps']['generalExpenses'] = $declarationGaps['generalExpenses'];
		$data['gaps']['travelExpenses'] = $declarationGaps['travelExpenses'];

		foreach(['result', 'profitShare', 'capitalShare', 'compensation', 'interest', 'youngFarmerExcess', 'gaec'] as $gap) {
			$data['gaps']['shares'.ucfirst($gap)] = $data['shares']['gaps'][$gap];
		}

		// Les calculs changés du 2143-SD puis du cadre C (R68)
		$data['changed'] = array_merge($declarationGaps['changed'], $data['shares']['gaps']['changed']);

		$receipts = CreditLib::getReceipts($data['taxReturn']['cases'], Form2143_2026Lib::class);
		CreditLib::keepReceipts($eFinancialYear, $receipts);

		$data['credit'] = self::getCredit($eFinancialYear, $saved['entries'], $data['cAssociate'], $receipts, EntryLib::getCreditHistory($eFinancialYear));

		$data['controls'] = ControlLib::getForm2143($eFinancialYear, $data);
		$data['isToFillOpen'] = ControlLib::isToFillOpen($data['controls']);

		return $data;

	}

	/**
	 * Ce que l'origine de la ligne du compte de l'exploitant débiteur dit du calcul : l'ouverture inconnue et
	 * l'exercice d'où elle vient, le calcul entier ne servant qu'à son détail. L'exercice passe par son libellé : le
	 * résultat part dans la photo du dépôt, qui ne garde pas d'élément.
	 */
	private static function getOperatorDebitOrigin(?array $operatorDebit): ?array {

		if($operatorDebit === NULL) {
			return NULL;
		}

		return [
			'isOpeningUnknown' => $operatorDebit['isOpeningUnknown'],
			'firstYear' => $operatorDebit['eFinancialYearFirst']->empty() ? NULL : $operatorDebit['eFinancialYearFirst']->getLabel(),
		];

	}

	/**
	 * Le renvoi (12) du 2146-bis : les comptes de HE puis de HJ, chacun au montant qu'il apporte à sa case.
	 *
	 * @return array{HE: array<string, int>, HJ: array<string, int>}
	 */
	private static function getExceptional2143(array $taxReturn): array {

		$exceptional = [];

		foreach(['HE', 'HJ'] as $case) {
			$exceptional[$case] = array_map(fn(float $balance) => (int)round(self::sign($case, Form2143_2026Lib::class) * $balance), $taxReturn['accounts'][$case]);
		}

		return $exceptional;

	}

	/**
	 * Les ventes du 2146 en trois colonnes, sous le code de leur colonne Total : l'exportation saisie, la France qui
	 * s'en déduit, puis la ligne des totaux, sous FR. Une exportation laissée vide laisse toute la vente en France.
	 *
	 * @param array<string, int> $cases Les cases de compute()
	 * @param array<string, ?int> $entered Les saisies de la 2143 par code
	 * @return array<string, array{france: int, export: int, total: int}>
	 */
	public static function getSales2143(array $cases, array $entered): array {

		$sales = [];

		foreach(Form2143_2026Lib::SALES as $total => [, $export]) {

			$exported = (int)$entered[$export];

			$sales[$total] = [
				'france' => $cases[$total] - $exported,
				'export' => $exported,
				'total' => $cases[$total],
			];

		}

		[$total] = Form2143_2026Lib::SALES_TOTAL;

		$sales[$total] = [
			'france' => $cases[$total] - array_sum(array_column($sales, 'export')),
			'export' => array_sum(array_column($sales, 'export')),
			'total' => $cases[$total],
		];

		return $sales;

	}

	/**
	 * Les lignes des ventes dont l'exportation dépasse le total, où se corrige la saisie. Le total des ventes ne se
	 * signale que seul : un rabais resté au compte 709 le fait passer sous la somme des lignes, et il peut alors être
	 * dépassé sans qu'aucune ligne le soit.
	 *
	 * @return string[]
	 */
	public static function getExportExceeds2143(array $sales): array {

		$exceeds = array_keys(array_filter($sales, fn(array $sale) => $sale['export'] > $sale['total']));
		$lines = array_values(array_intersect($exceeds, array_keys(Form2143_2026Lib::SALES)));

		return ($lines === []) ? $exceeds : $lines;

	}

	/**
	 * Les colonnes France des ventes et les totaux France et Exportation, sous leur code du Cerfa.
	 */
	private static function getSalesCases2143(array $sales): array {

		$cases = [];

		foreach(Form2143_2026Lib::SALES as $total => [$france]) {
			$cases[$france] = $sales[$total]['france'];
		}

		[$total, $france, $export] = Form2143_2026Lib::SALES_TOTAL;

		$cases[$france] = $sales[$total]['france'];
		$cases[$export] = $sales[$total]['export'];

		return $cases;

	}

	/**
	 * Les lignes du 2147 dont la fin d'exercice n'est pas le brut du 2144, sous la case brute, avec les deux montants :
	 * le 2147 compte toute la comptabilité, et le 2144 ce qu'il reste une fois l'activité annexe déclarée à part.
	 */
	private static function getFixedAssetsClosingGaps(array $cases, array $assets): array {

		$gaps = [];

		foreach($assets['rows'] as $gross => $values) {

			if($values['end'] !== $cases[$gross]) {
				$gaps[$gross] = [
					'fixedAssets' => $values['end'],
					'balanceSheet' => $cases[$gross],
				];
			}

		}

		return $gaps;

	}

	/**
	 * Le montant de chaque case de la 2143 que la comptabilité fait varier, par code : les montants du 2143-SD, celles
	 * des feuillets 2144 à 2150, celles de la 2151, de la 2151-bis et de la 2151-ter sous le préfixe de leurs saisies,
	 * et les cases à renseigner telles que saisies, détails écrits du 2146-bis exceptés. L'effectif moyen de la
	 * 2151-ter et ses apprentis et handicapés n'y entrent pas, comme HA à la 2139 : arrondi à l'unité comme les autres,
	 * sa décimale ferait voir un changement qui n'en est pas un. Une case vide vaut zéro, comme à la 2139
	 * (getCaseValues()). Les colonnes France et Exportation ne prennent que les codes du Cerfa : la colonne Exportation
	 * saisie est déjà sous le sien.
	 */
	public static function getCaseValues2143(array $taxReturnData): array {

		$declaration = array_filter(
			$taxReturnData['declaration']['cases'],
			fn(string $code) => Form2143_2026Lib::DECLARATION[$code][1] === DeclarationLib::AMOUNT,
			ARRAY_FILTER_USE_KEY
		);

		$cases = array_replace(
			array_map(fn(array $case) => $case['value'], $declaration),
			$taxReturnData['taxReturn']['cases'],
			self::getSalesCases2143($taxReturnData['sales']),
			$taxReturnData['assets']['cases'],
			$taxReturnData['amortizations']['cases'],
			$taxReturnData['excess']['cases'],
			$taxReturnData['loanCosts'],
			$taxReturnData['provisions']['cases'],
			$taxReturnData['debts']['cases'],
			array_combine(array_map(fn(string $code) => '2143-'.$code, array_keys($taxReturnData['result']['cases'])), array_column($taxReturnData['result']['cases'], 'value')),
			array_diff_key(
				array_combine(array_map(fn(string $code) => '2143-'.$code, array_keys($taxReturnData['details']['cases'])), array_column($taxReturnData['details']['cases'], 'value')),
				array_flip(Form2143_2026Lib::DETAILS_WORKFORCES)
			),
			array_map(fn(array $case) => $case['value'], array_diff_key($taxReturnData['toFill'], array_flip(Form2143_2026Lib::TEXTS)))
		);

		ksort($cases);

		return array_map(fn($value) => ($value === NULL) ? 0 : (int)round($value), $cases);

	}

	/**
	 * La liasse déposée est devenue la dernière au réel : l'exercice suivant est passé au micro-BA après le dépôt, et
	 * les subventions non encore rapportées se réintègrent depuis (CGI ann. III, art. 38 sexdecies OD). Toute photo
	 * porte l'origine de la ligne, posée à chaque calcul (refreshEntries()), et aucune liasse n'a été déposée avant
	 * qu'elle y entre.
	 */
	public static function isLastRealChange(array $taxReturnDataDeposited, array $taxReturnDataToday): bool {

		return (
			$taxReturnDataDeposited['result']['grantsLeft']['hasDetail'] === FALSE and
			$taxReturnDataToday['result']['grantsLeft']['hasDetail']
		);

	}

	/**
	 * Ce qui a changé entre une 2143 déposée et la même calculée aujourd'hui (R123), dans la forme de getChanges() :
	 * les cases, le net de l'actif, les lignes du 2152 (`disposals`) et les parts du cadre C (`shares`). La 2153 et
	 * la 2154 ne se comparent pas, comme la 2139-C et la 2139-D.
	 */
	public static function getChanges2143(array $taxReturnDataDeposited, array $taxReturnDataToday): array {

		$changes = self::NO_CHANGES;

		$valuesToday = self::getCaseValues2143($taxReturnDataToday);

		foreach(self::getCaseValues2143($taxReturnDataDeposited) as $code => $value) {

			if($valuesToday[$code] !== $value) {
				$changes['cases'][$code] = [
					'deposited' => $value,
					'today' => $valuesToday[$code],
				];
			}

		}

		foreach($taxReturnDataDeposited['taxReturn']['net'] as $gross => $net) {

			if($taxReturnDataToday['taxReturn']['net'][$gross] !== $net) {
				$changes['net'][$gross] = $taxReturnDataToday['taxReturn']['net'][$gross];
			}

		}

		$changes['disposals'] = self::getRowChanges(self::getDisposalRowValues2143($taxReturnDataDeposited['disposals']), self::getDisposalRowValues2143($taxReturnDataToday['disposals']));
		$changes['shares'] = self::getRowChanges(self::getShareRowValues($taxReturnDataDeposited), self::getShareRowValues($taxReturnDataToday));

		return $changes;

	}

	/**
	 * Les lignes du 2152 que compare R123 (FixedAsset2143Lib::computeDisposals()), sous leurs colonnes sur l'imprimé :
	 * une ligne par cession, une ligne `line-N` par ligne 14 à 21, et la ligne 22 en `total`. Une colonne que la
	 * cession ne sert pas vaut 0, comme une case vide (R14).
	 */
	protected static function getDisposalRowValues2143(array $disposals): array {

		$values = [];

		foreach($disposals['disposals'] as $row) {

			$disposal = $row['disposal'];
			$cases = [];

			foreach(Form2143_2026Lib::DISPOSAL_COLUMNS as $key => $column) {
				$cases[$column] = (int)$row['cases'][$key];
			}

			$values[$disposal['type'].'-'.$disposal[$disposal['type']]] = [
				'name' => match($disposal['type']) {
					'asset' => $disposal['accountLabel'].' '.$disposal['description'],
					'operation', 'title' => $disposal['description'],
				},
				'cases' => $cases,
			];

		}

		foreach($disposals['lines'] as $line => $columns) {
			$values['line-'.$line] = ['name' => NULL, 'cases' => self::getDisposalLineCases2143($columns)];
		}

		$values['total'] = ['name' => NULL, 'cases' => self::getDisposalLineCases2143($disposals['net'])];

		return $values;

	}

	/**
	 * Le court terme en colonne 11 et le long terme en colonne 12, sans la colonne qu'une ligne ne sert pas.
	 */
	private static function getDisposalLineCases2143(array $columns): array {

		$cases = [];

		foreach(['short', 'long'] as $key) {
			if($columns[$key] !== NULL) {
				$cases[Form2143_2026Lib::DISPOSAL_COLUMNS[$key]] = (int)$columns[$key];
			}
		}

		return $cases;

	}

	/**
	 * Les libellés des comptes que nomment la 2143 et ses contrôles : les comptes non classés, primes de
	 * remboursement comprises, les achats d'animaux comptés en GB, les produits et charges
	 * exceptionnels que détaille le 2146-bis (12), les amortissements d'améliorations du fonds, et les comptes que
	 * nomment les contrôles de WB, de SB, de WK et de la 2154.
	 */
	public static function getForm2143Descriptions(\financialYear\FinancialYear $eFinancialYear, array $taxReturnData): array {

		$compensationCredit = $taxReturnData['gaps']['compensationCredit'];
		$replacementIncome = $taxReturnData['gaps']['replacementIncome'];
		$penalties = $taxReturnData['gaps']['penalties'];

		return self::getDescriptions($eFinancialYear, array_merge(
			array_keys($taxReturnData['taxReturn']['unclassified']),
			($compensationCredit === []) ? [] : array_keys($compensationCredit['accounts']),
			($replacementIncome === []) ? [] : array_keys($replacementIncome['accounts']),
			($penalties === []) ? [] : array_keys($penalties['accounts']),
			array_keys($taxReturnData['gaps']['subsidiaryMissing']),
			array_keys($taxReturnData['gaps']['breedingPurchases']),
			array_keys($taxReturnData['taxReturn']['accounts']['HE']),
			array_keys($taxReturnData['taxReturn']['accounts']['HJ']),
			$taxReturnData['gaps']['improvementsAmortized']
		));

	}

	/**
	 * Les cases saisies en ligne, à renseigner ou pré-calculées, de la 2139, de la 2033 et de la 2143, avec les
	 * acomptes versés et les crédits de l'impôt sur les sociétés : leurs codes ne se rencontrent pas, lettres d'un
	 * côté, chiffres de l'autre, préfixe 2143- pour la 2143, dont les lettres recoupent celles de la 2139, et préfixe
	 * corporateTax pour l'impôt. PHP range une clé de tableau numérique en entier, et les codes se comparent en
	 * chaînes.
	 */
	public static function getEntered(): array {
		return array_merge(Form2139_2026Lib::TO_FILL, array_keys(Form2139_2026Lib::PRECOMPUTED), Form2033_2026Lib::TO_FILL, self::getPrecomputed2033(), Form2143_2026Lib::getEntered(), CorporateTaxLib::ENTERED);
	}

	/**
	 * Une case que l'écran de la 2139 laisse saisir. EntryLib::getCases() admet les cases de toutes les liasses : une
	 * case de la 2033, de la 2065 ou de la 2143 n'a pas de sens dans une 2139.
	 */
	public static function acceptCase2139(string $code): bool {

		return (
			in_array($code, Form2143_2026Lib::getEntered(), TRUE) === FALSE and
			in_array($code, Form2033_2026Lib::TO_FILL, TRUE) === FALSE and
			in_array($code, self::getPrecomputed2033(), TRUE) === FALSE and
			in_array($code, CorporateTaxLib::ENTERED, TRUE) === FALSE and
			Form2065_2026Lib::isCase($code) === FALSE
		);

	}

	/**
	 * Les cases pré-calculées de la 2033 : les sommes de comptes de PRECOMPUTED, la TVA collectée de ses
	 * déclarations, les divers que les cessions font réintégrer et déduire, et les amortissements excédentaires.
	 */
	public static function getPrecomputed2033(): array {
		return array_merge(array_map(strval(...), array_keys(Form2033_2026Lib::PRECOMPUTED)), [Form2033_2026Lib::COLLECTED_VAT], Form2033_2026Lib::DISPOSAL_PRECOMPUTED, [Form2033_2026Lib::EXCESS_REINTEGRATED]);
	}

	/**
	 * La valeur calculée de chaque case de PRECOMPUTED, arrondie comme une case, au sens de lecture de
	 * la case. Le capital versé ne se calcule que pour une société (Y17).
	 */
	public static function getPrecomputed(array $balances, bool $isCompany, string $formClass = Form2139_2026Lib::class): array {

		$computed = [];

		foreach(array_keys($formClass::PRECOMPUTED) as $code) {

			if(
				$code === self::PAID_CAPITAL and
				$isCompany === FALSE
			) {
				continue;
			}

			$computed[$code] = (int)round(self::sign($code, $formClass) * array_sum(self::getPrecomputedAccounts($balances, $code, $formClass)));

		}

		return $computed;

	}

	/**
	 * Les comptes qui composent une case pré-calculée, avec leur solde débit moins crédit : ceux que
	 * nomme PRECOMPUTED, ou le seul 1013 pour le capital versé quand le plan le subdivise. Le détail de
	 * la case les montre (R77).
	 */
	public static function getPrecomputedAccounts(array $balances, string $code, string $formClass = Form2139_2026Lib::class): array {

		$prefixes = $formClass::PRECOMPUTED[$code];

		if(
			$code === self::PAID_CAPITAL and
			array_filter(array_keys($balances), fn($accountLabel) => self::startsWith((string)$accountLabel, [self::PAID_CAPITAL_CALLED])) !== []
		) {
			$prefixes = [self::PAID_CAPITAL_CALLED];
		}

		$accounts = [];

		foreach($balances as $accountLabel => $balance) {
			if(self::startsWith((string)$accountLabel, $prefixes)) {
				$accounts[$accountLabel] = $balance;
			}
		}

		return $accounts;

	}

	/**
	 * Le formulaire de la liasse d'un exercice, déduit du régime et de l'impôt, et d'eux seuls (R1) :
	 *
	 * | | IR | IS |
	 * |---|---|---|
	 * | réel simplifié | 2139 | 2065 + 2033 |
	 * | réel normal | 2143 | 2065 + 2050 |
	 * | réel simplifié hors bénéfice agricole | aucun | 2065 + 2033 |
	 * | réel normal hors bénéfice agricole | aucun | 2065 + 2050 |
	 *
	 * Hors bénéfice agricole à l'impôt sur le revenu, la déclaration de résultat n'est pas une liasse du bénéfice
	 * agricole (une SCI dépose une 2072, une société civile holding déclare ses revenus de capitaux mobiliers) : le
	 * logiciel n'en nomme aucune plutôt que d'y mettre une 2139 ou une 2143.
	 *
	 * Il n'y en a aucun au micro, ni au livre des recettes, qui ne tient pas de bilan (CL-07), ni tant que
	 * l'impôt n'est pas saisi (CL-01). L'appelant peut passer l'impôt à lire à la place de celui saisi, et une
	 * activité annexe qui fait passer la société à l'IS l'emporte sur les deux (CL-02, article 75 du CGI).
	 */
	public static function getForm(\financialYear\FinancialYear $eFinancialYear, array $ancillary = [], ?string $incomeTax = NULL): ?string {

		$eFinancialYear->expects(['taxSystem', 'accountingMode', 'incomeTax']);

		if($eFinancialYear->isAccounting() === FALSE) {
			return NULL;
		}

		if($ancillary !== [] and $ancillary['state'] === self::ANCILLARY_CORPORATE_TAX) {
			$incomeTax = \financialYear\FinancialYear::IS;
		} else {
			$incomeTax ??= $eFinancialYear['incomeTax'];
		}

		return match($eFinancialYear['taxSystem']) {
			\financialYear\FinancialYear::MICRO_BA, \financialYear\FinancialYear::MICRO_ENTREPRISE => NULL,
			\financialYear\FinancialYear::BA_REEL_SIMPLIFIE => match($incomeTax) {
				\financialYear\FinancialYear::IR => self::FORM_2139,
				\financialYear\FinancialYear::IS => self::FORM_2065_2033,
				NULL => NULL,
			},
			\financialYear\FinancialYear::BA_REEL_NORMAL => match($incomeTax) {
				\financialYear\FinancialYear::IR => self::FORM_2143,
				\financialYear\FinancialYear::IS => self::FORM_2065_2050,
				NULL => NULL,
			},
			\financialYear\FinancialYear::REEL_SIMPLIFIE_GENERAL => match($incomeTax) {
				\financialYear\FinancialYear::IS => self::FORM_2065_2033,
				\financialYear\FinancialYear::IR, NULL => NULL,
			},
			\financialYear\FinancialYear::REEL_NORMAL_GENERAL => match($incomeTax) {
				\financialYear\FinancialYear::IS => self::FORM_2065_2050,
				\financialYear\FinancialYear::IR, NULL => NULL,
			},
		};

	}

	public static function isProduced(?string $form): bool {
		return ($form !== NULL and array_key_exists($form, self::FORMS));
	}

	/**
	 * @return class-string<FormLib>
	 */
	public static function getFormClass(string $form): string {
		return self::FORMS[$form]['class'];
	}

	public static function getFormYear(string $form): int {
		return self::FORMS[$form]['year'];
	}

	public static function getPhotoVersion(string $form): int {
		return self::FORMS[$form]['photoVersion'];
	}

	/**
	 * L'écran de la page de la liasse. La 2139 et la 2143 ne s'ouvrent que là où elles s'impriment (getPdfForm()), sauf
	 * une liasse déposée, qui s'ouvre sur l'écran de son formulaire : le dépôt fait foi. Elle se lit sur sa photo, qui a figé l'activité annexe du dépôt : une réponse ou des seuils venus
	 * après ne la cachent pas derrière une question à laquelle elle ne peut plus répondre.
	 *
	 * La 2033 s'ouvre sur son propre écran, que l'impôt saisi la demande ou que l'activité annexe fasse passer
	 * toute la structure à l'impôt sur les sociétés (D1, D2), derrière la même porte que la 2139, et quel que
	 * soit le plan comptable : sa correspondance lit les deux.
	 *
	 * Fermée, la page garde l'ordre des écrans du réel simplifié, l'impôt sur les sociétés en tête. Hors du plan
	 * agricole, la 2139 et la 2143 renvoient au plan comptable. Au réel normal, la porte demande l'impôt avant le
	 * plan, puisque c'est lui qui dit si la liasse lit le plan agricole (2143) ou les deux (2050).
	 */
	public static function getScreen(\financialYear\FinancialYear $eFinancialYear, ?bool $hasVat, array $ancillary, ?string $depositedForm): string {

		$eFinancialYear->expects(['plan', 'legalCategory']);

		$form = self::getForm($eFinancialYear);
		$formAncillary = self::getForm($eFinancialYear, $ancillary);
		$isAgricultural = ($eFinancialYear['plan'] === \financialYear\FinancialYear::AGRICULTURAL);

		// CL-08 : la photo d'une liasse déposée ne se lit que par l'écran de son formulaire, qui s'ouvre donc même
		// si l'impôt, l'activité annexe ou le régime ont changé depuis : le dépôt fait foi (décidé le 2026-10-30)
		if(
			$depositedForm !== NULL and
			$hasVat !== NULL
		) {
			return self::FORM_SCREENS[$depositedForm];
		}

		$pdfForm = self::getPdfForm($eFinancialYear);

		if(
			$pdfForm !== NULL and
			$hasVat !== NULL and
			in_array($ancillary['state'], self::ANCILLARY_CLOSED, TRUE) === FALSE
		) {
			return self::FORM_SCREENS[$pdfForm];
		}

		if(
			$formAncillary === self::FORM_2065_2033 and
			$hasVat !== NULL
		) {
			return self::SCREEN_FORM_2033;
		}

		// Un réel hors bénéfice agricole à l'impôt sur le revenu n'a pas de liasse que le logiciel produise (getForm()), et
		// la page le dit plutôt que de renvoyer au plan comptable, qui n'y changerait rien
		if(
			$eFinancialYear->isRealGeneral() and
			$eFinancialYear['incomeTax'] === \financialYear\FinancialYear::IR
		) {
			return self::SCREEN_NO_RETURN;
		}

		// D7 : le micro n'existe pas à l'impôt sur les sociétés, la page le dit au lieu de répondre en 404
		if(
			$eFinancialYear->isMicro() and
			$eFinancialYear->isCorporateTax()
		) {
			return self::SCREEN_MICRO_CORPORATE;
		}

		if(
			$eFinancialYear['incomeTax'] === \financialYear\FinancialYear::IS and
			self::isProduced($form) === FALSE
		) {
			return self::SCREEN_NOT_PRODUCED;
		}

		if(
			$isAgricultural === FALSE and
			(
				in_array($formAncillary, [self::FORM_2139, self::FORM_2143], TRUE) or
				($eFinancialYear->isReelNormal() === FALSE and $formAncillary === NULL)
			)
		) {
			return self::SCREEN_PLAN;
		}

		if(
			$ancillary['state'] === self::ANCILLARY_CORPORATE_TAX and
			self::isProduced($formAncillary) === FALSE
		) {
			return self::SCREEN_ANCILLARY_CORPORATE;
		}

		if($ancillary['state'] === self::ANCILLARY_INCOMPLETE) {
			return self::SCREEN_ANCILLARY_INCOMPLETE;
		}

		if(
			$form !== NULL and
			self::isProduced($form) === FALSE
		) {
			return self::SCREEN_NOT_PRODUCED;
		}

		return self::SCREEN_GATE;

	}

	/**
	 * Le formulaire que montre un écran de la page de la liasse, NULL pour un écran qui la ferme.
	 */
	public static function getScreenForm(string $screen): ?string {

		$form = array_search($screen, self::FORM_SCREENS, TRUE);

		// PHP range la clé '2139' en entier, et les formulaires se comparent en chaînes
		return ($form === FALSE) ? NULL : (string)$form;

	}

	/**
	 * Le formulaire que montre la page de la liasse pour un exercice, lu comme elle le lit : le régime, l'impôt,
	 * l'activité annexe et le formulaire d'un dépôt en cours, qui fait foi (CL-08). Un geste rattaché à la liasse le
	 * relit ainsi plutôt que de le recevoir du formulaire, que la structure peut réécrire.
	 */
	public static function getFormShown(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): ?string {

		$hasVat = \structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $eFinancialYear['startDate']);
		$ancillary = self::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear));
		$eDeposit = DepositLib::getCurrent($eFinancialYear);

		return self::getScreenForm(self::getScreen($eFinancialYear, $hasVat, $ancillary, $eDeposit->notEmpty() ? $eDeposit->getForm() : NULL));

	}

	/**
	 * Le formulaire de l'exploitant agricole à l'impôt sur le revenu que la liasse calcule pour l'exercice, et qui
	 * reçoit son PDF : la 2139 ou la 2143, depuis le plan comptable agricole seul (Y5), que leur correspondance lit.
	 * La page de la liasse ne s'ouvre que sur lui (getScreen()), pour que le PDF dise toujours ce que dit l'écran,
	 * sauf une liasse déposée, qui s'ouvre sur l'écran du formulaire qu'elle a déposé.
	 * La 2033, qui lit les deux plans, a son propre chemin.
	 */
	public static function getPdfForm(\financialYear\FinancialYear $eFinancialYear): ?string {

		$eFinancialYear->expects(['plan']);

		$form = self::getForm($eFinancialYear);

		if(
			in_array($form, [self::FORM_2139, self::FORM_2143], TRUE) and
			$eFinancialYear['plan'] === \financialYear\FinancialYear::AGRICULTURAL
		) {
			return $form;
		}

		return NULL;

	}

	/**
	 * Le millésime d'un exercice : l'année qui suit sa clôture (R2).
	 */
	public static function getYear(string $endDate): int {
		return (int)mb_substr($endDate, 0, 4) + 1;
	}

	/**
	 * Le millésime de l'exercice est celui de l'année qui suit sa clôture (R2). Il n'y en a qu'un :
	 * un exercice plus ancien le dit (CL-23), un exercice dont le formulaire n'est pas encore paru
	 * aussi (CL-22).
	 */
	public static function getVersionGap(\financialYear\FinancialYear $eFinancialYear, string $form): ?string {

		$year = self::getYear($eFinancialYear['endDate']);
		$formYear = self::getFormYear($form);

		if($year < $formYear) {
			return self::VERSION_BEHIND;
		} else if($year > $formYear) {
			return self::VERSION_AHEAD;
		} else {
			return NULL;
		}

	}

	/**
	 * Le dernier millésime paru, quand le code ne le connaît pas encore, sinon NULL : celui de l'année à partir
	 * de PUBLICATION_MONTH, celui de l'année précédente avant. Rien ne prévient de sa parution : le cron de veille
	 * des formulaires en fait une alerte sur le Discord de l'équipe, répétée chaque mois jusqu'à ce que le millésime
	 * du formulaire dans FORMS le rattrape.
	 */
	public static function getMissingYear(string $form, ?int $year = NULL, ?int $month = NULL): ?int {

		$year ??= \Clock::year();
		$month ??= (int)\Clock::format('n');

		$expected = ($month < self::PUBLICATION_MONTH) ? $year - 1 : $year;

		if(self::getFormYear($form) >= $expected) {
			return NULL;
		}

		return $expected;

	}

	/**
	 * Le montant de chaque case que la comptabilité fait varier, par code, dans l'ordre des onglets :
	 * les montants de la page 1 et du cadre G, la 2139-A et la section A de la 2139-B, puis la section B.
	 *
	 * Restent dehors les cases que la comptabilité ne touche pas : textes, dates, cases à cocher de la
	 * page 1, surfaces, effectif et assujettissement à la TVA de la section B. Le cadre F aussi, dont les cases se répètent par
	 * associé et suivent FS, qui est comparée ; le 2139-Bis et le 2139-E, qui se lisent par compte et
	 * n'ont pas de code de case.
	 *
	 * Une case vide vaut zéro : c'est ce que dit l'imprimé (R14), et ce qui évite de signaler comme un
	 * changement une case que le calcul d'aujourd'hui laisse vide là où la photo portait 0.
	 */
	public static function getCaseValues(array $taxReturnData): array {

		$values = [];

		foreach($taxReturnData['declaration']['cases'] as $code => $case) {

			if(DeclarationLib::CASES[$code][1] === DeclarationLib::AMOUNT) {
				$values[$code] = ($case['value'] === NULL) ? 0 : (int)round($case['value']);
			}

		}

		$cases = $taxReturnData['taxReturn']['cases'];
		ksort($cases);

		$values += $cases;

		foreach($taxReturnData['result']['cases'] as $code => $case) {

			if(
				in_array($code, ResultLib::AREAS, TRUE) or
				in_array($code, [ResultLib::WORKFORCE, ResultLib::VAT_LIABILITY], TRUE)
			) {
				continue;
			}

			$values[$code] = ($case['value'] === NULL) ? 0 : (int)round($case['value']);

		}

		return $values;

	}

	/**
	 * Ce qui a changé entre une liasse déposée et la même liasse calculée aujourd'hui (R123) :
	 * - `cases` : chaque case qui diffère, sa valeur déposée et celle d'aujourd'hui ;
	 * - `net` : la valeur nette d'aujourd'hui d'une ligne de l'actif, par sa case brute, quand ce net
	 *   diffère du net déposé. Brut et amortissement peuvent bouger du même montant sans que le net
	 *   bouge, et « Aujourd'hui » ne se pose jamais sur une case qui n'a pas bougé (planche i5) ;
	 * - `fixedAssets`, `disposals`, `provisions`, `excess`, `shares` : les lignes des annexes qui
	 *   diffèrent (getRowValues()), `[ligne => ['name' => ?string, 'cases' => [colonne => ['deposited', 'today']]]]`.
	 *
	 * Les libellés des comptes viennent de la photo pour le côté déposé, de la comptabilité pour le jour.
	 *
	 * Photo et calcul d'aujourd'hui portent les mêmes codes : le format 2 de la photo
	 * (getPhotoVersion()) n'a ajouté qu'une propriété à la fiche des associés. Le jour
	 * où une case entre dans la liasse ou en sort, c'est DepositLib::getFromPhoto(), seul lieu
	 * qui lit la photo, qui devra compléter les photos de l'ancien format : sans cela, la lecture d'un
	 * code absent de l'un des deux côtés lève.
	 */
	public static function getChanges(array $taxReturnDataDeposited, array $descriptionsDeposited, array $taxReturnDataToday, array $descriptionsToday): array {

		$changes = self::NO_CHANGES;

		$valuesToday = self::getCaseValues($taxReturnDataToday);

		foreach(self::getCaseValues($taxReturnDataDeposited) as $code => $value) {

			if($valuesToday[$code] !== $value) {
				$changes['cases'][$code] = [
					'deposited' => $value,
					'today' => $valuesToday[$code],
				];
			}

		}

		foreach($taxReturnDataDeposited['taxReturn']['net'] as $gross => $net) {

			if($taxReturnDataToday['taxReturn']['net'][$gross] !== $net) {
				$changes['net'][$gross] = $taxReturnDataToday['taxReturn']['net'][$gross];
			}

		}

		$rowsDeposited = self::getRowValues($taxReturnDataDeposited, $descriptionsDeposited);
		$rowsToday = self::getRowValues($taxReturnDataToday, $descriptionsToday);

		foreach($rowsDeposited as $section => $rows) {
			$changes[$section] = self::getRowChanges($rows, $rowsToday[$section]);
		}

		return $changes;

	}

	/**
	 * Les lignes des annexes que compare R123, par section : `[ligne => ['name' => ?string, 'cases' => [colonne => int]]]`.
	 * - `fixedAssets` et `disposals` (2139-Bis, cadres D et E) sont indexées par leur colonne sur l'imprimé,
	 *   pour que la carte dise où retrouver la valeur ; la valeur brute est en colonne 3 ou 5 selon la TVA ;
	 * - `provisions` et `excess` (2139-E, cadres A et B), dont l'imprimé ne numérote pas les colonnes ;
	 * - `shares` (2139-Ter, cadre F), indexées par code de part.
	 * La ligne des totaux a la clé `total`. `name` porte ce que l'UI ne peut pas retrouver seule : le compte,
	 * la cession, l'associé ; NULL quand la ligne est une constante que l'UI sait nommer.
	 */
	public static function getRowValues(array $taxReturnData, array $descriptions): array {

		$fixedAssets = $taxReturnData['fixedAssets'];
		$getFixedAssetCases = fn(array $cases) => [
			$fixedAssets['column'] => (int)$cases['gross'],
			7 => (int)$cases['previous'],
			8 => (int)$cases['dotation'],
		];

		$values = array_fill_keys(['fixedAssets', 'disposals', 'provisions', 'excess', 'shares'], []);

		foreach($fixedAssets['rows'] as $accountLabel => $row) {
			$accountLabel = (string)$accountLabel;
			$values['fixedAssets'][$accountLabel] = [
				'name' => $accountLabel.' '.$descriptions[$accountLabel],
				'cases' => $getFixedAssetCases($row['cases']),
			];
		}

		// e11 : l'imprimé ne totalise que les colonnes 5 à 8, la colonne 3 n'a pas de case de total
		$values['fixedAssets']['total'] = ['name' => NULL, 'cases' => array_diff_key($getFixedAssetCases($fixedAssets['cases']), [3 => TRUE])];

		$getDisposalCases = function(int $price, array $cases): array {
			$values = [11 => $price];
			foreach(FixedAssetLib::COLUMNS as $key => $column) {
				$values[$column] = $cases[$key];
			}
			return $values;
		};

		foreach($taxReturnData['disposals'] as $disposal) {
			$values['disposals'][$disposal['type'].'-'.$disposal[$disposal['type']]] = [
				'name' => match($disposal['type']) {
					'asset', 'provision' => $disposal['accountLabel'].' '.$disposal['description'],
					'operation', 'title' => $disposal['description'],
				},
				// Une cession à classer n'a pas de colonnes 12 à 15 : l'imprimé les laisse vides (R14)
				'cases' => $getDisposalCases(
					($disposal['price'] === NULL) ? 0 : (int)round($disposal['price']),
					$disposal['isClassified'] ? $disposal['cases'] : array_fill_keys(array_keys(FixedAssetLib::COLUMNS), 0)
				),
			];
		}

		$values['disposals']['total'] = ['name' => NULL, 'cases' => $getDisposalCases($taxReturnData['disposalTotals']['price'], $taxReturnData['disposalTotals']['cases'])];

		$values = array_replace($values, self::getProvisionRowValues($taxReturnData));
		$values['shares'] = self::getShareRowValues($taxReturnData);

		return $values;

	}

	/**
	 * Les lignes des parts des associés, que la 2139 (2139-Ter, cadre F) et la 2143 (2143-SD, cadre C) calculent de la
	 * même façon (ShareLib::compute()), indexées par code de part.
	 */
	protected static function getShareRowValues(array $taxReturnData): array {

		$values = [];

		foreach($taxReturnData['shares']['associates'] as $associate => $shares) {
			$values[(string)$associate] = [
				'name' => $taxReturnData['cAssociate'][$associate]->getName(),
				'cases' => array_map(fn(array $share) => (int)$share['value'], $shares),
			];
		}

		// e7 : le total du résultat se compare par sous-colonne, comme le tableau l'écrit (R97). Un total net
		// signé ne dirait pas laquelle a bougé quand les associés ont des signes opposés.
		$totalCases = [];

		foreach($taxReturnData['shares']['totals'] as $code => $total) {

			if($code === ShareLib::RESULT) {

				foreach($taxReturnData['shares']['resultColumns']['totals'] as $column => $columnTotal) {
					$totalCases[ShareLib::RESULT_TOTALS[$column]] = (int)$columnTotal;
				}

			} else {
				$totalCases[$code] = (int)$total;
			}

		}

		$values['total'] = ['name' => NULL, 'cases' => $totalCases];

		return $values;

	}

	/**
	 * Les lignes des provisions et de l'excédent d'amortissement, que la 2139 (2139-E) et la 2033 (2033-D)
	 * calculent de la même façon et comparent ligne par ligne.
	 */
	protected static function getProvisionRowValues(array $taxReturnData): array {

		$values = ['provisions' => [], 'excess' => []];

		foreach($taxReturnData['provisions']['lines'] as $line => $provision) {
			$values['provisions'][$line] = ['name' => NULL, 'cases' => $provision['cases']];
		}

		$values['provisions']['total'] = ['name' => NULL, 'cases' => $taxReturnData['provisions']['total']];

		foreach($taxReturnData['excess']['categories'] as $category => $excess) {
			$values['excess'][$category] = ['name' => NULL, 'cases' => $excess['cases']];
		}

		$values['excess']['total'] = ['name' => NULL, 'cases' => $taxReturnData['excess']['total']];

		return $values;

	}

	/**
	 * Les lignes d'une section qui diffèrent. Une ligne présente d'un seul côté se compare à zéro : une
	 * immobilisation acquise après le dépôt n'a pas de ligne dans la liasse déposée, et c'est bien 0 que
	 * celle-ci déclarait pour elle (R14).
	 */
	protected static function getRowChanges(array $rowsDeposited, array $rowsToday): array {

		$changes = [];

		// Les totaux restent en dernier, après une ligne qui n'existe qu'aujourd'hui
		$rows = array_diff_key($rowsDeposited + $rowsToday, ['total' => TRUE]) + ['total' => $rowsDeposited['total']];

		foreach($rows as $row => $values) {

			$casesDeposited = array_key_exists($row, $rowsDeposited) ? $rowsDeposited[$row]['cases'] : [];
			$casesToday = array_key_exists($row, $rowsToday) ? $rowsToday[$row]['cases'] : [];

			$cases = [];

			// Une colonne absente d'un côté vaut 0 : la ligne n'existe que de l'autre côté, ou la valeur brute
			// est passée de la colonne 3 à la colonne 5 si l'assujettissement a changé depuis le dépôt
			foreach($casesDeposited + $casesToday as $column => $value) {

				$deposited = $casesDeposited[$column] ?? 0;
				$today = $casesToday[$column] ?? 0;

				if($deposited !== $today) {
					$cases[$column] = [
						'deposited' => $deposited,
						'today' => $today,
					];
				}

			}

			if($cases !== []) {
				$changes[(string)$row] = [
					'name' => $values['name'],
					'cases' => $cases,
				];
			}

		}

		return $changes;

	}

	/**
	 * La durée de l'exercice en mois, que demande l'en-tête de la 2139-A (R16), mois de début et de
	 * fin compris : un exercice commence un premier jour et finit un dernier jour de mois.
	 */
	public static function getMonths(\financialYear\FinancialYear $eFinancialYear): int {

		[$startYear, $startMonth] = array_map(intval(...), explode('-', $eFinancialYear['startDate']));
		[$endYear, $endMonth] = array_map(intval(...), explode('-', $eFinancialYear['endDate']));

		return ($endYear - $startYear) * 12 + $endMonth - $startMonth + 1;

	}

	/**
	 * Les mois d'une période, le jour de clôture compris, chaque jour d'un mois entamé comptant pour un trentième de
	 * mois, comme le veut BOI-IS-LIQ-20-20 § 50 pour le plafond du taux réduit d'impôt sur les sociétés.
	 */
	public static function getProratedMonths(string $startDate, string $endDate): float {

		$interval = new \DateTimeImmutable($startDate)->diff(new \DateTimeImmutable($endDate)->modify('+1 day'));

		return $interval->y * 12 + $interval->m + $interval->d / 30;

	}

	private static function sign(string $case, string $formClass): int {
		return self::isCredit($case, $formClass) ? -1 : 1;
	}

	/**
	 * Le numéro sans ses zéros de fin, qui est celui du compte du plan qu'il prolonge sans le subdiviser.
	 */
	private static function getBare(string $accountLabel): string {
		return rtrim($accountLabel, '0');
	}

	private static function startsWith(string $accountLabel, array $prefixes): bool {

		foreach($prefixes as $prefix) {
			if(str_starts_with($accountLabel, $prefix)) {
				return TRUE;
			}
		}

		return FALSE;

	}

}
?>
