<?php
namespace bank;

class MethodLib {

	/**
	 * Libellés bancaires caractéristiques d'un moyen de paiement, écrits en syntaxe LIKE
	 * (`%` = n'importe quelle suite de caractères).
	 *
	 * Deux consommateurs, d'où cette syntaxe unique :
	 * - `cash\SuggestionLib::getForCashflow()` les passe tels quels à un `LIKE` SQL sur `memo` ;
	 * - `self::getByText()` les compile en expression régulière pour analyser un libellé en PHP.
	 *
	 * L'ordre fait la priorité : le premier moyen dont un motif reconnaît le libellé est retenu.
	 * Stripe et SumUp passent donc avant tout le reste, leur versement restant l'encaissement d'un
	 * compte de paiement même quand son libellé porte « virement » ; la carte ferme la marche, `%carte%` étant le motif
	 * le plus générique de la liste — « VIR SEPA CARTE ZEN » est un virement avant d'être une carte.
	 *
	 * La plupart des banques abrègent la carte en « CB » sans jamais écrire le mot : 2 724 des 13 451
	 * mouvements qu'aucun motif ne reconnaissait sur la dev du 17/09/2026 portent « CB » (en tête,
	 * « remise CB », « com CB », « paiement CB ») ou la forme masquée « CB****1234 » des relevés, et
	 * aucun mouvement déjà reconnu ne change de moyen, la carte fermant la marche.
	 *
	 * Chaque motif finit par `%` : l'expression régulière n'est jamais ancrée en fin de libellé, et un
	 * motif qui l'oublie ancre le `LIKE` seul. « Rem 3 chq » suivi du lieu de la remise était ainsi un
	 * chèque pour `getByText()` et rien pour le cahier, qui ne le proposait jamais.
	 *
	 * Les variantes accentuées et non accentuées sont toutes deux nécessaires : côté PHP la
	 * comparaison est désaccentuée et les fusionne, mais côté SQL le résultat dépend de la
	 * collation de la table.
	 */
	const SCHEMES = [
		\payment\MethodLib::ONLINE_CARD => ['%stripe%'],
		\payment\MethodLib::SUMUP_CARD => ['%sumup%'],
		\payment\MethodLib::CASH => [
			'vrst%', 'versement %', 'vers%espece%', 'ret%espece%', 'ret%dab%', 'ret%distrib%', '%espèce%', '%espece%'
		],
		\payment\MethodLib::CHECK => ['rem%cheq%', 'rem%chq%', '%chèque%', '%cheque%'],
		\payment\MethodLib::DIRECT_DEBIT => ['%prélèvement%', '%prelevement%', '%prlv%'],
		// Avant le virement : la banque écrit un Wero « VIR INST … WERO », que `vir%` lirait comme un virement
		\payment\MethodLib::WERO => ['%wero%'],
		\payment\MethodLib::TRANSFER => ['%virement%', '%sepa%', 'vir%'],
		\payment\MethodLib::BILL_EXCHANGE => ['%effet%'],
		\payment\MethodLib::CARD => ['remise%carte%', '%carte%', '%cb %', '%cb*%'],
	];

	/**
	 * Motifs compilés, indexés par fqn de moyen de paiement.
	 *
	 * Mémoïsation sans clé de structure : `SCHEMES` est une constante de code, elle ne dépend
	 * d'aucun tenant. Le résultat de `getByText()`, lui, dépend de la collection reçue et n'est
	 * jamais mémoïsé.
	 */
	private static ?array $patterns = NULL;

	private static ?\Transliterator $transliterator = NULL;

	public static function getSchemesByFqn(?string $fqn): array {

		return self::SCHEMES[$fqn ?? ''] ?? [];

	}

	/**
	 * Moyens de paiement que le libellé d'un mouvement bancaire (memo + nom du tiers) laisse
	 * reconnaître, sous forme de fqn et par ordre de priorité décroissante — tableau vide si aucun
	 * motif ne s'y reconnaît.
	 *
	 * Indépendant de la structure : c'est la lecture du libellé, pas le choix d'un moyen existant.
	 */
	public static function getFqnsByText(string $text): array {

		$description = self::normalize($text);

		if($description === '') {
			return [];
		}

		$fqns = [];

		foreach(self::getPatterns() as $fqn => $pattern) {

			if(preg_match($pattern, $description) === 1) {
				$fqns[] = $fqn;
			}

		}

		return $fqns;

	}

	/**
	 * Moyen de paiement de la structure déduit du libellé d'un mouvement bancaire, élément vide si
	 * aucun motif ne s'y reconnaît.
	 */
	public static function getByText(string $text, \Collection $cMethod): \payment\Method {

		foreach(self::getFqnsByText($text) as $fqn) {

			foreach($cMethod as $eMethod) {

				// Le moyen de paiement reconnu peut ne pas exister pour cette structure : les motifs
				// suivants gardent alors leur chance plutôt que d'abandonner la détection.
				// Le mode SumUp existe désactivé dans toute structure qui ne l'a pas relié : il ne doit pas y capter un virement
				if(
					$eMethod['fqn'] === $fqn and
					($fqn !== \payment\MethodLib::SUMUP_CARD or $eMethod['status'] === \payment\Method::ACTIVE)
				) {
					return $eMethod;
				}

			}

		}

		return new \payment\Method();

	}

	/**
	 * Renseigne `suggestedMethod` sur des mouvements qui viennent d'être lus chez la banque, avant
	 * leur insertion.
	 *
	 * Trois signaux, du plus sûr au plus général, chacun ne parlant que si le précédent s'est tu :
	 *
	 * 1. le code opération que la banque attache à la transaction — elle nomme le moyen, il n'y a
	 *    plus à le deviner. Sa signification est propre à chaque réseau bancaire, d'où la clé
	 *    (compte, code) ;
	 * 2. l'empreinte du libellé, telle que la structure a déjà comptabilisé ou rapproché les
	 *    mouvements qui la portent. C'est ce qui rattrape les libellés ne nommant aucun moyen
	 *    (échéance de prêt, cotisation) et, surtout, les conventions propres à chaque structure :
	 *    sur un versement Stripe, toutes ne comptabilisent pas la même chose ;
	 * 3. les motifs de libellé, qui restent le filet tant que rien n'a été appris.
	 */
	public static function suggestMethodCollection(\Collection $cCashflow, \Collection $cMethod): void {

		$learnedByTransactionCode = self::getLearnedByTransactionCode($cCashflow);
		$learnedByFingerprint = self::getLearnedByFingerprint($cCashflow);

		foreach($cCashflow as $eCashflow) {

			$transactionCodeKey = self::getTransactionCodeKey($eCashflow);
			$fingerprint = $eCashflow['fingerprint'] ?? NULL;

			$methodId = ($transactionCodeKey === NULL) ? NULL : ($learnedByTransactionCode[$transactionCodeKey] ?? NULL);
			$methodId ??= ($fingerprint === NULL) ? NULL : ($learnedByFingerprint[$fingerprint] ?? NULL);

			$eMethod = ($methodId === NULL) ? new \payment\Method() : self::getById($methodId, $cMethod);

			// Le moyen appris peut avoir été désactivé depuis, ou ne pas figurer dans la collection
			// que l'appelant a retenue : les motifs gardent alors leur chance.
			if($eMethod->empty()) {
				$eMethod = self::getByText(($eCashflow['memo'] ?? '').' '.($eCashflow['name'] ?? ''), $cMethod);
			}

			$eCashflow['suggestedMethod'] = $eMethod;

		}

	}

	/**
	 * Les propriétés sont lues avec `??` : un parseur qui ne connaît pas le code opération ne pose
	 * pas la clé du tout (cas de l'OFX), il ne la pose pas à NULL.
	 */
	private static function getTransactionCodeKey(\bank\Cashflow $eCashflow): ?string {

		$transactionCode = $eCashflow['transactionCode'] ?? NULL;
		$eBankAccount = $eCashflow['account'] ?? new \bank\BankAccount();

		if($transactionCode === NULL or $eBankAccount->empty()) {
			return NULL;
		}

		return $eBankAccount['id'].'|'.$transactionCode;

	}

	/**
	 * Moyen le plus souvent retenu par la structure pour chaque couple (compte, code opération)
	 * présent dans le lot, en id de moyen de paiement.
	 */
	private static function getLearnedByTransactionCode(\Collection $cCashflow): array {

		$accountIds = [];
		$codes = [];

		foreach($cCashflow as $eCashflow) {

			if(self::getTransactionCodeKey($eCashflow) === NULL) {
				continue;
			}

			$accountIds[$eCashflow['account']['id']] = TRUE;
			$codes[$eCashflow['transactionCode']] = TRUE;

		}

		if($codes === []) {
			return [];
		}

		// Le produit cartésien peut ramener des couples absents du lot ; ils sont écartés à la lecture
		$cCashflowHistory = \bank\Cashflow::model()
			->select(['id', 'account', 'transactionCode'])
			->whereAccount('IN', array_keys($accountIds))
			->whereTransactionCode('IN', array_keys($codes))
			->getCollection();

		return self::getMajority($cCashflowHistory, fn(\bank\Cashflow $eCashflow) => self::getTransactionCodeKey($eCashflow));

	}

	/**
	 * Moyen le plus souvent retenu par la structure pour chaque empreinte de libellé présente dans
	 * le lot, en id de moyen de paiement.
	 */
	private static function getLearnedByFingerprint(\Collection $cCashflow): array {

		$fingerprints = [];

		foreach($cCashflow as $eCashflow) {

			$fingerprint = $eCashflow['fingerprint'] ?? NULL;

			if($fingerprint !== NULL) {
				$fingerprints[$fingerprint] = TRUE;
			}

		}

		if($fingerprints === []) {
			return [];
		}

		$cCashflowHistory = \bank\Cashflow::model()
			->select(['id', 'fingerprint'])
			->whereFingerprint('IN', array_keys($fingerprints))
			->getCollection();

		return self::getMajority($cCashflowHistory, fn(\bank\Cashflow $eCashflow) => $eCashflow['fingerprint'] ?? NULL);

	}

	/**
	 * Moyen majoritaire par clé, à partir de mouvements déjà comptabilisés ou rapprochés.
	 */
	private static function getMajority(\Collection $cCashflow, \Closure $getKey): array {

		$methodByCashflow = self::getMethodByCashflow($cCashflow->getIds());

		$counters = [];

		foreach($cCashflow as $eCashflow) {

			$key = $getKey($eCashflow);
			$methodId = $methodByCashflow[$eCashflow['id']] ?? NULL;

			if($key === NULL or $methodId === NULL) {
				continue;
			}

			$counters[$key][$methodId] = ($counters[$key][$methodId] ?? 0) + 1;

		}

		$learned = [];

		foreach($counters as $key => $distribution) {

			arsort($distribution);
			$learned[$key] = array_key_first($distribution);

		}

		return $learned;

	}

	/**
	 * Moyen de paiement des écritures et des rapprochements rattachés à chaque mouvement, en id,
	 * indexé par id de mouvement. Un mouvement dont les moyens ne s'accordent pas est écarté : il
	 * n'apprend rien.
	 *
	 * Le rapprochement compte autant que l'écriture : une structure qui rapproche ses factures
	 * reçues sans rien comptabiliser choisit le moyen à ce moment-là, et ne l'écrit nulle part
	 * ailleurs.
	 */
	private static function getMethodByCashflow(array $cashflowIds): array {

		if($cashflowIds === []) {
			return [];
		}

		$cOperationCashflow = \journal\OperationCashflow::model()
			->select([
				'cashflow' => ['id'],
				'operation' => ['id', 'paymentMethod' => ['id']],
			])
			->join(\journal\Operation::model(), 'm1.operation = m2.id')
			->where('m2.paymentMethod IS NOT NULL')
			->where('m1.cashflow', 'IN', $cashflowIds)
			->getCollection();

		$cReconciliation = Reconciliation::model()
			->select(['cashflow', 'paymentMethod'])
			->whereCashflow('IN', $cashflowIds)
			->wherePaymentMethod('!=', NULL)
			->getCollection();

		$methodByCashflow = [];

		$retain = function(int $cashflowId, int $methodId) use(&$methodByCashflow): void {

			if(array_key_exists($cashflowId, $methodByCashflow) === FALSE) {
				$methodByCashflow[$cashflowId] = $methodId;
			} else if($methodByCashflow[$cashflowId] !== $methodId) {
				$methodByCashflow[$cashflowId] = NULL;
			}

		};

		foreach($cOperationCashflow as $eOperationCashflow) {
			$retain($eOperationCashflow['cashflow']['id'], $eOperationCashflow['operation']['paymentMethod']['id']);
		}

		foreach($cReconciliation as $eReconciliation) {
			$retain($eReconciliation['cashflow']['id'], $eReconciliation['paymentMethod']['id']);
		}

		return array_filter($methodByCashflow, fn(?int $methodId) => $methodId !== NULL);

	}

	private static function getById(int $id, \Collection $cMethod): \payment\Method {

		foreach($cMethod as $eMethod) {

			if($eMethod['id'] === $id) {
				return $eMethod;
			}

		}

		return new \payment\Method();

	}

	public static function isTextMatchingSchemes(string $text, array $schemes): bool {

		$patterns = array_filter(array_unique(array_map(self::getPattern(...), $schemes)));

		return preg_match('/'.implode('|', $patterns).'/u', self::normalize($text)) === 1;

	}

	private static function getPatterns(): array {

		if(self::$patterns === NULL) {

			self::$patterns = array_map(
				function(array $schemes) {

					// Un motif vide reconnaîtrait n'importe quel libellé : il n'a rien à faire dans l'alternative
					$patterns = array_filter(array_unique(array_map(self::getPattern(...), $schemes)));

					return '/'.implode('|', $patterns).'/u';

				},
				self::SCHEMES
			);

		}

		return self::$patterns;

	}

	/**
	 * Traduit un motif LIKE en expression régulière, sur un libellé déjà normalisé.
	 *
	 * Chaque fragment littéral est précédé d'une frontière de mot, sans quoi `vir%` se reconnaîtrait
	 * dans « ser<b>vir</b> » et `%carte%` dans « Des<b>carte</b>s » — le `LIKE` SQL, lui, est ancré
	 * au début du libellé et n'a jamais eu ce défaut. Pas de frontière en fin de fragment en
	 * revanche : les motifs tronqués (`rem%cheq%`) doivent continuer à reconnaître « cheque ».
	 */
	private static function getPattern(string $scheme): string {

		$fragments = array_map(
			fn(string $part) => $part === ''
				? ''
				: (preg_match('/^\w/u', $part) === 1 ? '\b' : '').preg_quote($part, '/'),
			explode('%', self::normalize($scheme))
		);

		// Un `%` en bordure ne dit rien de plus qu'une expression non ancrée
		while($fragments !== [] and reset($fragments) === '') {
			array_shift($fragments);
		}

		while($fragments !== [] and end($fragments) === '') {
			array_pop($fragments);
		}

		return implode('.*', $fragments);

	}

	/**
	 * Minuscules, accents retirés, espaces réduits : les libellés bancaires arrivent en casse et en
	 * encodage variables, et une comparaison désaccentuée évite d'avoir à écrire chaque motif deux fois.
	 */
	private static function normalize(string $text): string {

		str_utf8($text);

		$text = mb_strtolower($text, 'UTF-8');

		self::$transliterator ??= \Transliterator::createFromRules(':: NFD; :: [:Nonspacing Mark:] Remove; :: NFC;', \Transliterator::FORWARD);

		if(self::$transliterator !== NULL) {
			$text = self::$transliterator->transliterate($text);
		}

		return trim(preg_replace('/\s+/u', ' ', $text));

	}

}
