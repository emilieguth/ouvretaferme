<?php
namespace financialYear;

/**
 * L'autre côté des points de clôture que le logiciel ne peut pas trancher seul.
 *
 * Deux points de la clôture confrontent un solde comptable à un papier que le logiciel n'a pas :
 * les cotisations personnelles à l'avis d'appel de la MSA, le capital restant dû de chaque emprunt
 * au tableau d'amortissement de la banque. Le premier côté se calcule, le second se lit. Tant que
 * personne ne saisit ce second côté, le point ne peut rien dire de plus que « comparez vous-même ».
 *
 * Une ligne porte donc ce que dit la pièce, pour un compte et un exercice. L'écart s'en déduit, et
 * avec lui l'écriture qui le régularise.
 *
 * Le montant est une propriété typée et non une clé de json libre, pour la même raison que partout
 * ailleurs : c'est build() qui applique les contraintes du schéma, et l'API emprunte le même
 * chemin que le web.
 */
class ReconciliationLib extends \financialYear\ReconciliationCrud {

	/**
	 * Les points que ce Lib accepte : quatre qui se confrontent à une pièce extérieure, et quatre dont la
	 * ligne ne porte qu'un groupe d'écritures, les factures non parvenues et à établir, les charges
	 * et produits constatés d'avance, la ventilation des ventes de produits finis, et la part privée des
	 * charges mixtes, qui a une ligne et un groupe par compte de charge.
	 */
	const CHECK_SOCIAL = 'social';
	const CHECK_LOAN = 'loan';
	const CHECK_BANK = 'bank';
	const CHECK_VAT = 'vat';
	const CHECK_ACCRUAL = 'accrual';
	const CHECK_DEFERRAL = 'deferral';
	const CHECK_SALE_BREAKDOWN = 'sale701';
	const CHECK_PRIVATE_SHARE = 'privateShare';
	const CHECK_LOAN_INTEREST = 'loanInterest';
	const CHECK_ASSOCIATE_ACCOUNT = 'associateAccount';
	const CHECK_DEPOSIT = 'deposit';
	const CHECK_PAYROLL = 'payroll';
	const CHECK_PLACEMENT = 'placement';

	const CHECK_KEYS = [self::CHECK_SOCIAL, self::CHECK_LOAN, self::CHECK_LOAN_INTEREST, self::CHECK_BANK, self::CHECK_VAT, self::CHECK_ASSOCIATE_ACCOUNT, self::CHECK_DEPOSIT, self::CHECK_PAYROLL, self::CHECK_PLACEMENT, self::CHECK_ACCRUAL, self::CHECK_DEFERRAL, self::CHECK_SALE_BREAKDOWN, self::CHECK_PRIVATE_SHARE];

	/**
	 * Les deux comptes d'arrivée de la TVA, et les deux seules lignes que son point confronte.
	 *
	 * Un montant ne porte pas son sens : devoir 10 224,72 € et se voir reconnaître un crédit de
	 * 10 224,72 € s'écrivent avec les mêmes chiffres. La déclaration ne les met d'ailleurs pas dans
	 * la même case, et n'en remplit jamais qu'une. L'écran fait pareil, ce qui rend le désaccord de
	 * sens saisissable — c'est l'écart le plus grave et le seul qu'un montant unique ne saurait dire.
	 */
	const VAT_DEBIT = \account\AccountSetting::VAT_DEBIT_CLASS;
	const VAT_CREDIT = \account\AccountSetting::VAT_CREDIT_CLASS;

	/**
	 * Un crédit de TVA a deux destinations, et le logiciel ne peut pas choisir à la place de
	 * l'exploitant : le reporter sur l'exercice suivant, ou en demander le remboursement, auquel cas
	 * il devient une créance sur l'État. Mesuré le 2026-08-24 sur les bases de développement : quatre
	 * structures mouvementent le compte de report, quatre celui de remboursement, et aucune les deux.
	 * Le remboursement n'est donc pas un cas de bord, et supposer le report se tromperait une fois
	 * sur deux.
	 */
	const VAT_REIMBURSE = \account\AccountSetting::VAT_REIMBURSE_CLASS;

	const VAT_REPORT = 'report';
	const VAT_REFUND = 'refund';

	/**
	 * L'écart en deçà duquel la confrontation de TVA est un arrondi et non une erreur, la tolérance
	 * de `\vat\CerfaLib::RATE_TAX_TOLERANCE` (décidé le 2026-11-17). La déclaration arrondit chaque
	 * ligne à l'euro (CGI, art. 1724 ; notice 3517-AGR-SD 2025), soit 0,50 € au plus par ligne, mais une
	 * déclaration déposée hors du logiciel ne dit pas combien de lignes elle compte.
	 */
	const VAT_ROUNDING_LIMIT = 1.0;

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['financialYear', 'checkKey', 'accountLabel', 'amount'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['amount'];
	}

	/**
	 * La ligne qui porte une écriture proposée avant toute saisie, créée sans montant si elle
	 * n'existe pas encore : le virement de TVA, et les factures non parvenues et à établir.
	 *
	 * L'écriture de virement est proposée avant toute saisie : c'est le geste que treize structures
	 * sur dix-huit n'ont jamais fait, et rien ne justifie de le retenir derrière un champ facultatif.
	 * Il faut donc un endroit où retenir son hash, et la table n'en a pas d'autre. Les factures non
	 * parvenues et à établir n'ont pas non plus de montant à confronter : leur ligne porte la clé du
	 * point en guise de compte, le groupe couvrant des dizaines de comptes.
	 *
	 * Le montant reste NULL et non zéro : la colonne dit ce que la déclaration porte, et « personne
	 * n'a encore rien lu » n'est pas « la déclaration dit zéro ». C'est pour ce seul cas que la
	 * colonne est nullable.
	 */
	public static function getEntryHolder(FinancialYear $eFinancialYear, string $checkKey, string $accountLabel): Reconciliation {

		$eReconciliation = Reconciliation::model()
			->select(Reconciliation::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereCheckKey($checkKey)
			->whereAccountLabel($accountLabel)
			->get();

		if($eReconciliation->exists()) {
			return $eReconciliation;
		}

		$eReconciliationNew = new Reconciliation([
			'financialYear' => $eFinancialYear,
			'checkKey' => $checkKey,
			'accountLabel' => $accountLabel,
			'amount' => NULL,
			'source' => Reconciliation::MANUAL,
		]);

		self::create($eReconciliationNew);

		return $eReconciliationNew;

	}

	/**
	 * Enregistre un montant lu dans la pièce déposée, sans écraser une saisie.
	 *
	 * Ce que l'utilisateur a écrit lui-même l'emporte toujours : il a pu corriger une lecture fausse,
	 * ou saisir le bon chiffre d'un document que le logiciel ne sait pas lire. Écraser sa correction
	 * au prochain dépôt la lui reprendrait sans qu'il l'ait demandé.
	 *
	 * Rend TRUE quand le montant a été enregistré, ce qui permet à l'appelant de le dire.
	 */
	public static function recordExtracted(FinancialYear $eFinancialYear, string $checkKey, string $accountLabel, float $amount): bool {

		$eReconciliation = Reconciliation::model()
			->select(Reconciliation::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereCheckKey($checkKey)
			->whereAccountLabel($accountLabel)
			->get();

		if($eReconciliation->exists() and $eReconciliation['source'] === Reconciliation::MANUAL) {
			return FALSE;
		}

		$eReconciliationNew = new Reconciliation([
			'financialYear' => $eFinancialYear,
			'checkKey' => $checkKey,
			'accountLabel' => $accountLabel,
			'amount' => $amount,
			'source' => Reconciliation::EXTRACTED,
		]);

		if($eReconciliation->exists()) {

			$eReconciliation['amount'] = $amount;
			$eReconciliation['source'] = Reconciliation::EXTRACTED;

			self::update($eReconciliation, ['amount', 'source']);

		} else {
			self::create($eReconciliationNew);
		}

		return TRUE;

	}

	/**
	 * Les rapprochements d'un point, indexés par le compte confronté.
	 *
	 * Indexés par compte parce que c'est ainsi que l'écran les consomme : il parcourt les soldes de
	 * la balance et demande, pour chacun, ce que la pièce en dit.
	 */
	/** Le groupe d'écritures qu'un point a produit, ou NULL : il vit sur une des lignes du point, et il suffit d'en trouver une. */
	public static function getEntryHash(\Collection $cReconciliation): ?string {

		$eReconciliation = $cReconciliation->find(fn($e) => $e['hash'] !== NULL)->first();

		return ($eReconciliation === NULL) ? NULL : $eReconciliation['hash'];

	}

	public static function getByCheck(FinancialYear $eFinancialYear, string $checkKey): \Collection {

		if($eFinancialYear->empty()) {
			return new \Collection();
		}

		return Reconciliation::model()
			->select(Reconciliation::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereCheckKey($checkKey)
			->getCollection(index: 'accountLabel');

	}

	/** La ligne qui a produit un groupe d'écritures, pour retrouver depuis le journal le point qui l'a écrit. */
	public static function getByHash(FinancialYear $eFinancialYear, string $hash): Reconciliation {

		return Reconciliation::model()
			->select(Reconciliation::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereHash($hash)
			->get();

	}

	/**
	 * Enregistre ce que dit la pièce pour un compte, ou remplace ce qui y était.
	 *
	 * L'élément est construit par l'appelant, qui a fait passer le montant par build() : le Lib ne
	 * décide que de l'insertion ou de la mise à jour, l'appelant n'ayant aucune raison de savoir si
	 * une ligne existait déjà.
	 */
	public static function record(FinancialYear $eFinancialYear, string $checkKey, string $accountLabel, Reconciliation $eReconciliation): void {

		$eReconciliationExisting = Reconciliation::model()
			->select(Reconciliation::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereCheckKey($checkKey)
			->whereAccountLabel($accountLabel)
			->get();

		if($eReconciliationExisting->exists()) {

			$eReconciliationExisting['amount'] = $eReconciliation['amount'];
			// Une saisie reprend la main sur une lecture : c'est le geste par lequel on corrige ce que
			// le logiciel a mal lu, et la note qui annonce une lecture automatique doit disparaître.
			$eReconciliationExisting['source'] = Reconciliation::MANUAL;

			self::update($eReconciliationExisting, ['amount', 'source']);

		} else {

			$eReconciliation['financialYear'] = $eFinancialYear;
			$eReconciliation['checkKey'] = $checkKey;
			$eReconciliation['accountLabel'] = $accountLabel;
			$eReconciliation['source'] = Reconciliation::MANUAL;

			self::create($eReconciliation);

		}

	}

	/**
	 * Les lignes d'écriture qui régularisent un écart, chacune avec son sens et son montant.
	 *
	 * Le sens vient de l'écart, et il n'est pas symétrique d'un point à l'autre. Sur les cotisations,
	 * un appel supérieur à ce qui est enregistré manque de charge : elle se constate au débit du
	 * compte de charge et augmente la dette au crédit du compte de la caisse.
	 *
	 * Sur un emprunt, un capital comptable inférieur au tableau vient d'une échéance passée en
	 * totalité en capital : le compte d'emprunt a été trop débité, et l'écriture le recrédite. Mais
	 * ce qui n'était pas du capital n'est pas forcément de l'intérêt — une échéance contient aussi
	 * l'assurance emprunteur, et les deux ne vont pas au même endroit du compte de résultat :
	 * l'intérêt est une charge financière, l'assurance une charge d'exploitation. Le logiciel ne peut
	 * pas les distinguer, le tableau de la banque si : d'où la part d'assurance, que l'appelant
	 * transmet et qui vaut zéro par défaut.
	 *
	 * Rend un tableau vide quand aucune écriture n'est proposée. C'est le cas de l'emprunt dans
	 * l'autre sens : échéance non enregistrée, capital passé en intérêts, plusieurs causes possibles
	 * et aucune plus probable que les autres. Une écriture suggérée au hasard coûte plus cher qu'une
	 * écriture absente.
	 *
	 * Aucune requête : les comptes arrivent résolus par la page, qui les a lus une fois au plan.
	 */
	public static function getEntryLines(string $checkKey, float $gap, array $accounts, float $insurance = 0.0): array {

		if(round($gap, 2) === 0.0) {
			return [];
		}

		$amount = round(abs($gap), 2);
		$isMissing = ($gap < 0);

		$lines = match($checkKey) {

			self::CHECK_SOCIAL => $isMissing
				? [self::line($accounts['charge'], \journal\Operation::DEBIT, $amount), self::line($accounts['debt'], \journal\Operation::CREDIT, $amount)]
				: [self::line($accounts['debt'], \journal\Operation::DEBIT, $amount), self::line($accounts['charge'], \journal\Operation::CREDIT, $amount)],

			// Rien de proposé quand la comptabilité porte plus de capital que le tableau.
			self::CHECK_LOAN => $isMissing
				? self::getLoanLines($accounts, $amount, $insurance)
				: [],

		};

		// Un compte que le plan ne connaît pas ne peut pas recevoir d'écriture. Le cas arrive : une
		// structure qui n'a jamais mouvementé de compte d'assurance n'en a pas forcément un. Mieux
		// vaut alors ne rien proposer que d'annoncer une écriture sur un compte qui n'existe pas.
		foreach($lines as $line) {

			if($line['eAccount']->empty()) {
				return [];
			}

		}

		return $lines;

	}

	/**
	 * La régularisation d'un emprunt : le capital recrédité, sa contrepartie ventilée.
	 *
	 * La part d'assurance est bornée à l'écart : au-delà, la ligne d'intérêts passerait en négatif et
	 * l'écriture cesserait d'être équilibrée. C'est la page qui refuse une saisie hors bornes ; ici on
	 * s'assure seulement que rien d'absurde ne s'écrit.
	 *
	 * Les trois lignes sont toujours rendues, y compris celles à 0,00 € : l'écran a besoin des deux
	 * lignes de charge pour que la ventilation se recalcule à la saisie, et une ligne qui n'existe pas
	 * dans la table ne peut pas apparaître quand l'utilisateur lui donne un montant. C'est
	 * `getOperations()` qui écarte les lignes nulles au moment d'écrire — un journal n'a que faire
	 * d'une ligne à zéro, qui s'y lirait comme une erreur de saisie.
	 */
	private static function getLoanLines(array $accounts, float $amount, float $insurance): array {

		$insurance = min(max(round($insurance, 2), 0.0), $amount);
		$interests = round($amount - $insurance, 2);

		return [
			self::line($accounts['interests'], \journal\Operation::DEBIT, $interests),
			self::line($accounts['insurance'], \journal\Operation::DEBIT, $insurance),
			self::line($accounts['loan'], \journal\Operation::CREDIT, $amount),
		];

	}

	/**
	 * L'écriture qui vire les comptes de TVA en TVA à décaisser ou en crédit à reporter.
	 *
	 * Contrairement aux deux autres points, elle ne dépend pas de l'écart : c'est l'écriture normale
	 * de fin de période, celle que la déclaration appelle, et elle vire ce que la comptabilité
	 * contient, juste ou faux. Un écart avec la déclaration ne se règle pas par une écriture — il se
	 * règle en corrigeant une saisie ou en rectifiant la déclaration —, et c'est pourquoi l'écran
	 * avertit sans proposer de solder l'écart. Seul l'arrondi de la déclaration à l'euro s'y ajoute
	 * (`getVatRoundingLines()`).
	 *
	 * Mesuré le 2026-08-24 sur les bases de développement : les deux comptes d'arrivée existent dans
	 * tous les plans, mais cinq bases sur dix-huit seulement y ont jamais écrit. L'écriture manque
	 * donc presque partout faute d'avoir été passée, et c'est le seul défaut que le point sache
	 * établir tout seul.
	 *
	 * Aucune requête : les comptes arrivent résolus par la page, qui les a lus une fois au plan.
	 */
	public static function getVatEntryLines(array $toClear, float $net, array $accounts, string $creditDestination = self::VAT_REPORT): array {

		if($toClear === [] or round($net, 2) === 0.0) {
			return [];
		}

		$lines = [];

		foreach($toClear as $accountLabel => $account) {

			$amount = round($account['amount'], 2);

			if($amount === 0.0) {
				continue;
			}

			// Le sens qui solde : un compte débiteur se crédite, un compte créditeur se débite.
			$lines[] = self::line(
				['eAccount' => $account['eAccount'], 'accountLabel' => (string)$accountLabel],
				($amount > 0) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
				abs($amount)
			);

		}

		// La contrepartie, et le sens dit lequel des comptes la reçoit : plus de déductible que de
		// collectée donne un crédit, l'inverse une dette à décaisser. Le crédit va au compte que
		// l'exploitant a désigné — report ou remboursement —, la dette n'a qu'une destination.
		$lines[] = ($net > 0)
			? self::line($accounts[$creditDestination] ?? $accounts['credit'], \journal\Operation::DEBIT, round($net, 2))
			: self::line($accounts['debit'], \journal\Operation::CREDIT, round(abs($net), 2));

		// Un compte que le plan ne connaît pas ne peut pas recevoir d'écriture. Les deux comptes
		// d'arrivée sont dans les trois plans génériques et dans les vingt plans de développement
		// (vérifié le 2026-08-24) : le cas ne devrait donc pas se présenter, mais un plan se modifie.
		foreach($lines as $line) {

			if($line['eAccount']->empty()) {
				return [];
			}

		}

		return $lines;

	}

	/**
	 * Ce que l'arrondi de la déclaration change à l'écriture de virement, vide quand l'écart n'est pas
	 * un arrondi.
	 *
	 * La déclaration de TVA est arrondie à l'euro le plus proche (CGI, art. 1724), ligne par ligne
	 * (notice 3517-AGR-SD 2025), et la comptabilité garde ses centimes : le compte d'arrivée porte alors
	 * quelques centimes de plus ou de moins que le montant déclaré. La liquidation du logiciel les
	 * solde déjà en 658 ou 758 (`\vat\VatLib`, « Équilibrages des arrondis ») ; la clôture fait de même
	 * quand la déclaration a été liquidée ailleurs, dans le sens de la liquidation : déclarer plus de
	 * TVA due ou moins de crédit que la comptabilité est une charge, l'inverse un produit.
	 *
	 * Deux lignes équilibrées, la ligne du compte d'arrivée en dernier : la page pose le hash de
	 * l'écriture sur la ligne de rapprochement de la dernière ligne, qui est celle du montant déclaré.
	 *
	 * Un arrondi ne se reconnaît que sur une seule ligne confrontée, des deux côtés renseignée : deux
	 * lignes en écart, ou un montant déclaré du côté que la comptabilité ne porte pas, sont un
	 * désaccord que l'écran décrit autrement.
	 */
	public static function getVatRoundingLines(array $balances, array $accounts): array {

		$balancesGap = array_filter($balances, fn($balance) => ($balance['gap'] !== NULL and round($balance['gap'], 2) !== 0.0));

		if(count($balancesGap) !== 1) {
			return [];
		}

		$balance = reset($balancesGap);

		if($balance['accounting'] === NULL or $balance['stated'] === NULL or abs($balance['gap']) >= self::VAT_ROUNDING_LIMIT) {
			return [];
		}

		// Un montant déclaré à centimes n'a pas été arrondi : la déclaration « ne doit pas comporter de
		// centimes » (notice 3517-AGR-SD 2025), et l'écart reste un désaccord.
		if(round($balance['stated'], 2) !== round($balance['stated'])) {
			return [];
		}

		// Une dette déclarée plus haute, ou une créance déclarée plus basse, que la comptabilité ne le dit
		$isCharge = ($balance['side'] === 'debit') ? ($balance['gap'] < 0) : ($balance['gap'] > 0);

		$account = $isCharge ? $accounts['charge'] : $accounts['product'];

		if($account['eAccount']->empty() or $balance['eAccount']->empty()) {
			return [];
		}

		$amount = round(abs($balance['gap']), 2);

		return [
			self::line($account, $isCharge ? \journal\Operation::DEBIT : \journal\Operation::CREDIT, $amount),
			self::line(['eAccount' => $balance['eAccount'], 'accountLabel' => (string)$balance['accountNumber']], $isCharge ? \journal\Operation::CREDIT : \journal\Operation::DEBIT, $amount),
		];

	}

	/**
	 * L'écriture de virement qui porte l'arrondi, vide quand elle ne mouvemente pas le compte d'arrivée,
	 * ou quand l'arrondi irait sur un compte absent du plan.
	 *
	 * Les deux lignes de l'arrondi s'ajoutent à l'écriture compte par compte, et non à sa suite : le
	 * compte d'arrivée reçoit le montant déclaré en une seule ligne, comme la liquidation l'écrit. Une
	 * écriture déjà passée se relit ici telle que le journal la rend, d'où la reconstruction de chaque
	 * ligne.
	 *
	 * Une écriture passée avec un premier arrondi, puis réenregistrée après la correction du montant
	 * déclaré, ne porte que le nouvel arrondi, en une seule ligne.
	 */
	public static function withVatRounding(array $entry, array $rounding, array $accountsRounding): array {

		[$roundingLine, $arrivalLine] = $rounding;

		$labelsRounding = [(string)$accountsRounding['charge']['accountLabel'], (string)$accountsRounding['product']['accountLabel']];

		$signed = [];
		$accounts = [];
		$signedRounding = 0.0;

		$arrivalLabel = (string)$arrivalLine['accountLabel'];
		$entryTransfer = [];

		foreach($entry as $line) {

			// Un arrondi déjà passé retourne au compte d'arrivée, dont il était la contrepartie : celui
			// qui s'ajoute se calcule sur le virement seul.
			if(in_array((string)$line['accountLabel'], $labelsRounding, TRUE)) {
				$line['eAccount'] = $arrivalLine['eAccount'];
				$line['accountLabel'] = $arrivalLabel;
			}

			$entryTransfer[] = $line;

		}

		foreach(array_merge($entryTransfer, [$roundingLine, $arrivalLine]) as $line) {

			$accountLabel = (string)$line['accountLabel'];
			$amount = ($line['type'] === \journal\Operation::DEBIT) ? $line['amount'] : -$line['amount'];

			if(in_array($accountLabel, $labelsRounding, TRUE)) {
				$signedRounding = round($signedRounding + $amount, 2);
				continue;
			}

			$signed[$accountLabel] = round(($signed[$accountLabel] ?? 0.0) + $amount, 2);
			$accounts[$accountLabel] ??= ['eAccount' => $line['eAccount'], 'accountLabel' => $accountLabel];

		}

		if(in_array($arrivalLabel, array_map(fn($line) => (string)$line['accountLabel'], $entry), TRUE) === FALSE) {
			return [];
		}

		$lines = [];

		foreach(array_keys($signed) as $accountLabel) {

			// Un numéro de compte en clé de tableau devient un entier
			$accountLabel = (string)$accountLabel;

			if($accountLabel === $arrivalLabel or $signed[$accountLabel] === 0.0) {
				continue;
			}

			$lines[] = self::line($accounts[$accountLabel], ($signed[$accountLabel] > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT, abs($signed[$accountLabel]));

		}

		if($signedRounding !== 0.0) {

			$accountRounding = ($signedRounding > 0) ? $accountsRounding['charge'] : $accountsRounding['product'];

			if($accountRounding['eAccount']->empty()) {
				return [];
			}

			$lines[] = self::line($accountRounding, ($signedRounding > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT, abs($signedRounding));

		}

		$lines[] = self::line($accounts[$arrivalLabel], ($signed[$arrivalLabel] > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT, abs($signed[$arrivalLabel]));

		return $lines;

	}

	/**
	 * Une ligne d'écriture : le compte tel que le plan le connaît, son numéro, son sens, son montant.
	 *
	 * Le libellé, la pièce et le tiers restent vides sur les écritures d'un point à pièce extérieure,
	 * qui les tiennent du groupe entier ; une facture non parvenue ou à établir porte les siens, et
	 * `name` nomme le tiers même quand il n'a pas encore de fiche.
	 */
	public static function line(array $account, string $type, float $amount, ?string $description = NULL, ?string $document = NULL, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty(), string $name = ''): array {

		return [
			'eAccount' => $account['eAccount'],
			'accountLabel' => $account['accountLabel'],
			'type' => $type,
			'amount' => $amount,
			'description' => $description,
			'document' => $document,
			'eThirdParty' => $eThirdParty,
			'name' => $name,
		];

	}

	/**
	 * Passe l'écriture qui régularise un écart, en remplaçant celle qu'un enregistrement précédent
	 * aurait laissée.
	 *
	 * Le groupe précédent part d'abord : le laisser doublerait la régularisation au lieu de la
	 * corriger, exactement comme pour l'affectation du résultat. C'est aussi ce qui permet de
	 * corriger un montant confronté après coup sans accumuler les écritures.
	 *
	 * L'écriture est datée du dernier jour de l'exercice : elle constate une situation à cette date,
	 * pas un mouvement du jour où l'utilisateur clique.
	 *
	 * Le journal et la lettre du groupe suivent le point : les régularisations vont aux opérations
	 * diverses, les factures non parvenues et à établir comme les charges et produits constatés
	 * d'avance au journal extournable, que l'ouverture de l'exercice suivant contre-passe, et qui naît
	 * ici au premier enregistrement.
	 *
	 * Rend les écritures créées, chacune sous l'index de sa ligne (`getOperations()`).
	 */
	public static function writeEntry(FinancialYear $eFinancialYear, Reconciliation $eReconciliation, array $entryLines, string $description): \Collection {

		[$eJournalCode, $hashLetter] = match($eReconciliation['checkKey']) {
			self::CHECK_ACCRUAL => [\journal\JournalCodeLib::askReversable(), \journal\JournalSetting::HASH_LETTER_ACCRUAL],
			self::CHECK_DEFERRAL => [\journal\JournalCodeLib::askReversable(), \journal\JournalSetting::HASH_LETTER_DEFERRAL],
			self::CHECK_SOCIAL, self::CHECK_LOAN, self::CHECK_VAT, self::CHECK_SALE_BREAKDOWN, self::CHECK_PRIVATE_SHARE => [\journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD), \journal\JournalSetting::HASH_LETTER_RECONCILIATION],
		};

		Reconciliation::model()->beginTransaction();

		if($eReconciliation['hash'] !== NULL) {
			\journal\OperationLib::deleteClosingEntry($eReconciliation['hash']);
		}

		$hash = \journal\OperationLib::generateHash($hashLetter);

		$cOperation = self::getOperations($eFinancialYear, $entryLines, $description, $hash, $eJournalCode);

		foreach($cOperation as $eOperation) {
			\journal\OperationLib::create($eOperation);
		}

		// Pas de hash retenu quand rien n'a été écrit : un hash sans écriture ferait échouer la
		// suppression au prochain enregistrement.
		$eReconciliation['hash'] = $cOperation->empty() ? NULL : $hash;

		self::update($eReconciliation, ['hash']);

		Reconciliation::model()->commit();

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_RECONCILE_ENTRY, [
			'financialYear' => $eFinancialYear,
			'checkKey' => $eReconciliation['checkKey'],
			'nOperation' => $cOperation->count(),
		]);

		return $cOperation;

	}

	/**
	 * Les écritures de la régularisation, telles que les lignes les décrivent.
	 *
	 * Chaque écriture porte une pièce : la clôture refuse un exercice dont une écriture n'en a pas, et
	 * les siennes ne peuvent pas la bloquer. Une ligne qui n'en apporte pas reçoit celle des
	 * écritures de clôture, la même que le virement du compte de l'exploitant.
	 *
	 * Chaque écriture garde l'index de sa ligne, qui relie ce que la ligne porte de plus à l'écriture
	 * créée (`ClosingDeferralLib::writeEntry()`).
	 */
	public static function getOperations(FinancialYear $eFinancialYear, array $entryLines, string $description, string $hash, \journal\JournalCode $eJournalCode): \Collection {

		if($entryLines === []) {
			return new \Collection();
		}

		$document = new FinancialYearUi()->getTranslation('close', FinancialYearUi::getYear($eFinancialYear));

		$common = [
			'financialYear' => $eFinancialYear,
			'journalCode' => $eJournalCode,
			'hash' => $hash,
			'date' => $eFinancialYear['endDate'],
			'documentDate' => $eFinancialYear['endDate'],
			// Écriture de régularisation : aucun règlement ne lui correspond.
			'paymentDate' => NULL,
		];

		$cOperation = new \Collection();

		foreach($entryLines as $index => $line) {

			// Une ligne à zéro n'entre pas au journal : elle vient de la ventilation, où l'un des deux
			// côtés est vide dans le cas courant.
			if(round($line['amount'], 2) === 0.0) {
				continue;
			}

			$cOperation[$index] = new \journal\Operation($common + [
				'account' => $line['eAccount'],
				'accountNumber' => $line['eAccount']->notEmpty() ? $line['eAccount']['class'] : NULL,
				// Le numéro complet du compte mouvementé, et non la classe du plan : c'est ce compte-là
				// qui porte le solde que l'écriture régularise.
				'accountLabel' => $line['accountLabel'],
				'thirdParty' => $line['eThirdParty'],
				'description' => ($line['description'] === NULL) ? $description : $line['description'],
				'document' => ($line['document'] === NULL) ? $document : $line['document'],
				'type' => $line['type'],
				'amount' => $line['amount'],
			]);

		}

		return $cOperation;

	}

	/**
	 * Le couple type / référence d'une pièce sur une ligne d'un point, ou deux chaînes vides et un
	 * fail quand la ligne n'en reçoit pas.
	 *
	 * Aucune requête : le point arrive tel que getChecks() l'a construit.
	 */
	public static function getFileTarget(array $check, string $reference): array {

		// Une pièce par compte : un avis MSA par exploitant, un tableau d'amortissement par emprunt
		if(in_array($reference, self::getAccountLabels($check)) === FALSE) {
			\Fail::log('Reconciliation::accountNotReconcilable');
			return ['', ''];
		}

		// Un point peut confronter une ligne sans pièce à elle : la paie n'a qu'un récapitulatif, posé
		// sur la ligne des salaires, et les intérêts se lisent sur le tableau déposé pour le capital
		if($check['balances'][$reference]['hasFile'] === FALSE) {
			\Fail::log('Reconciliation::fileNotExpected');
			return ['', ''];
		}

		return [self::getFileType($check['key']), $reference];

	}

	/**
	 * Le type de pièce qu'attend un point de clôture.
	 *
	 * Sans default : une clé inconnue doit échouer bruyamment plutôt que de ranger un avis MSA sous
	 * un type au hasard, d'où il ne serait jamais relu.
	 */
	public static function getFileType(string $checkKey): string {

		return match($checkKey) {
			self::CHECK_SOCIAL => FileLib::TYPE_SOCIAL,
			self::CHECK_LOAN => FileLib::TYPE_LOAN,
			self::CHECK_BANK => FileLib::TYPE_BANK,
			self::CHECK_VAT => FileLib::TYPE_VAT,
			self::CHECK_ASSOCIATE_ACCOUNT => FileLib::TYPE_ASSOCIATE_ACCOUNT,
			self::CHECK_DEPOSIT => FileLib::TYPE_DEPOSIT,
			self::CHECK_PAYROLL => FileLib::TYPE_PAYROLL,
			self::CHECK_PLACEMENT => FileLib::TYPE_PLACEMENT,
		};

	}

	/**
	 * La famille de comptes qu'un point confronte.
	 *
	 * Sert à ouvrir le plan comptable là où il faut agir : sur les cotisations ou sur les emprunts,
	 * et non sur les mille comptes du plan, où il faudrait retrouver les siens.
	 *
	 * Sans default, comme le type de pièce : une clé inconnue doit échouer plutôt que d'ouvrir un
	 * plan non filtré en laissant croire que c'est le bon.
	 */
	public static function getAccountPrefix(string $checkKey): string {

		return match($checkKey) {
			self::CHECK_BANK => \account\AccountSetting::BANK_ACCOUNT_CLASS,
			self::CHECK_SOCIAL => (string)\account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS,
			self::CHECK_LOAN => (string)\account\AccountSetting::LOANS_CLASS,
			self::CHECK_VAT => (string)\account\AccountSetting::VAT_CLASS,
			// Les intérêts se saisissent emprunt par emprunt : leurs lignes sont celles des comptes 16
			self::CHECK_LOAN_INTEREST => (string)\account\AccountSetting::LOANS_CLASS,
			self::CHECK_ASSOCIATE_ACCOUNT => \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS,
			self::CHECK_DEPOSIT => \account\AccountSetting::DEPOSIT_CLASS,
			// Les lignes de la paie sont les racines 641 et 645, d'intitulés distincts : le plan ne s'ouvre
			// jamais d'ici, et la racine commune ne sert qu'à garder le match sans default
			self::CHECK_PAYROLL => '64',
			self::CHECK_PLACEMENT => \account\AccountSetting::PLACEMENT_CLASS,
		};

	}

	/**
	 * Le montant de la pièce se compare-t-il au solde de cette ligne ?
	 *
	 * Pas sur un compte courant d'associé débiteur au dernier jour : c'est l'associé qui doit de
	 * l'argent à la structure, une situation irrégulière pour le gérant d'une SARL et une anomalie
	 * partout ailleurs. Un relevé ne la confirme pas, elle se régularise d'abord, et le statut
	 * « Solde débiteur » de la ligne le dit déjà (décidé le 13/10/2026).
	 */
	public static function acceptAmount(string $checkKey, array $balance): bool {

		return ($checkKey !== self::CHECK_ASSOCIATE_ACCOUNT or $balance['amount'] >= 0.0);

	}

	/**
	 * Les comptes qu'un point accepte de confronter, tels que la clôture les a calculés.
	 *
	 * Sert à vérifier ce qui arrive en POST : le formulaire ne propose que les comptes de la balance,
	 * mais un POST se fabrique à la main, et rien n'empêcherait d'y glisser un compte que l'exercice
	 * ne mouvemente pas. La ligne créée serait invisible à l'écran et fausserait silencieusement le
	 * total des écarts.
	 *
	 * Aucune requête : le point arrive tel que getChecks() l'a construit.
	 */
	public static function getAccountLabels(array $check): array {

		// array_keys() rend des entiers pour les numéros de compte, PHP ayant converti les clés à
		// l'insertion. Ce sont des libellés de compte, et ils repartent en base comme tels.
		return array_map(strval(...), array_keys($check['balances'] ?? []));

	}

	/**
	 * L'écart entre le solde comptable et ce que dit la pièce, ou NULL tant qu'elle n'a rien dit.
	 *
	 * Le signe est celui du solde comptable moins la pièce : positif, la comptabilité porte plus que
	 * le papier. Ce qu'il faut en écrire dépend du point et se décide ailleurs.
	 *
	 * L'arrondi au centime n'est pas une précaution de style : les soldes viennent d'une somme de
	 * décimaux, et un écart de 2,8e-14 € afficherait un point non conforme sans rien à corriger.
	 */
	public static function getGap(float $accountingAmount, ?float $statedAmount): ?float {

		if($statedAmount === NULL) {
			return NULL;
		}

		return round($accountingAmount - $statedAmount, 2);

	}

}
?>
