<?php
namespace journal;

/**
 * Le lettrage tel que le grand livre le montre (lots A et B du chantier engagement, planche
 * « lettrage au grand livre » arbitrée le 06/10/2026) : la lettre de chaque écriture
 * arrêtée à une date, l'étoile de celles lettrées après elle, et le filtre sur l'état de lettrage.
 *
 * L'étoile se lit, elle ne s'écrit pas. Délettrer après la date la retire sans rien écrire dans
 * l'exercice regardé, qui peut être clos : c'est ce que font Sage, Inqom et Pennylane, qui
 * n'écrivent jamais dans un exercice clos pour un lettrage posé après lui.
 */
class BookLib {

	const LETTERED = 'lettered';
	const UNLETTERED = 'unlettered';
	const PARTIAL = 'partial';

	/** Le plus grand nombre d'écritures d'une grille du grand livre (`chunk()`). */
	const CHUNK = 100;

	/**
	 * Le nombre d'écritures d'une page du grand livre (`paginate()`), qu'un compte seul peut dépasser : un
	 * compte n'est jamais coupé d'une page à l'autre.
	 */
	const MAX_BY_PAGE = 500;

	/**
	 * Le nombre d'écritures à partir duquel une page du grand livre se confine (`prepareChunks()`), ce
	 * qu'atteint seulement un compte seul sur sa page (`paginate()`). Une page peinte en entier se met en page
	 * en entier, au chargement et à chaque changement de largeur : le meilleur de huit
	 * passes dans Chrome, le 2026-12-07, à 1375 px, donne 230 ms pour 2 356 écritures, 288 ms pour 3 064 et
	 * 508 ms pour 4 986. Confiné, le livre de 4 986 écritures se met en page en 40 à 47 ms, mais un saut de
	 * la barre de défilement montre un écran blanc le temps que les tranches atteintes le soient. Sous 3 000
	 * écritures, une mise en page entière reste sous 300 ms ; celle du livre de 2 356 écritures en une seule
	 * grille, avant les tranches, prenait 233 ms.
	 */
	const CONFINED = 3000;

	/** Les choix du filtre, dans l'ordre du déroulant. */
	public static function getLetteringChoices(): array {
		return [self::LETTERED, self::UNLETTERED, self::PARTIAL];
	}

	/**
	 * Le filtre de lettrage demandé, ou NULL. Il n'existe qu'à l'engagement : le livre des recettes
	 * et la trésorerie ne lettrent pas, et un filtre qui ne trie rien laisserait l'écran mentir.
	 */
	public static function getLettering(\financialYear\FinancialYear $eFinancialYear, ?string $lettering): ?string {

		if(
			$eFinancialYear->isAccrualEnabled() === FALSE or
			in_array($lettering, self::getLetteringChoices(), TRUE) === FALSE
		) {
			return NULL;
		}

		return $lettering;

	}

	/**
	 * La date d'arrêté : la fin de l'exercice par défaut, qui laisse le grand livre tel qu'il était.
	 * Une date hors de l'exercice retombe sur ce défaut, le grand livre se lisant par exercice.
	 */
	public static function getStopDate(\financialYear\FinancialYear $eFinancialYear, ?string $date): string {

		if(
			$date === NULL or
			\util\DateLib::isValid($date) === FALSE or
			$date < $eFinancialYear['startDate'] or
			$date > $eFinancialYear['endDate']
		) {
			return $eFinancialYear['endDate'];
		}

		return $date;

	}

	/**
	 * Les filtres de l'écran, normalisés comme la recherche les appliquera : un filtre qui ne trierait
	 * rien n'est pas retenu, sans quoi son jeton annoncerait ce que l'écran ne fait pas. La date
	 * d'arrêté n'y figure que si elle n'est pas celle par défaut, qui laisse le grand livre entier.
	 *
	 * @return array<string, string> Les clés sont les paramètres de l'adresse.
	 */
	public static function readFilters(\financialYear\FinancialYear $eFinancialYear, ?string $accountLabel, \thirdParty\ThirdParty $eThirdParty, ?string $lettering, ?string $date): array {

		$filters = [];

		if($accountLabel !== NULL and $accountLabel !== '') {
			$filters['accountLabel'] = $accountLabel;
		}

		if($eThirdParty->notEmpty()) {
			$filters['thirdParty'] = (string)$eThirdParty['id'];
		}

		$lettering = self::getLettering($eFinancialYear, $lettering);

		if($lettering !== NULL) {
			$filters['lettering'] = $lettering;
		}

		$date = self::getStopDate($eFinancialYear, $date);

		if($date !== self::getStopDate($eFinancialYear, NULL)) {
			$filters['date'] = $date;
		}

		return $filters;

	}

	/**
	 * Les écritures du grand livre telles que l'écran et le PDF les montrent : arrêtées à la date
	 * `maxDate` de la recherche, chacune avec sa lettre, puis filtrées sur `lettering`. Le filtre ne
	 * garde que les comptes de tiers (401, 404 et 411, arbitré le 06/10/2026) : sans eux, « non
	 * lettrées » rendrait chaque ligne de banque ou de charges, qu'on ne lettre jamais.
	 *
	 * L'API lit `OperationLib::getAllForBook()` directement : elle ne publie pas la lettre, et n'a pas
	 * à payer les deux requêtes qui la décrivent.
	 */
	public static function getOperations(\Search $search): \Collection {

		$eFinancialYear = $search->get('financialYear');

		$cOperation = OperationLib::getAllForBook($search);

		self::attachLettering($cOperation, $eFinancialYear, self::getStopDate($eFinancialYear, $search->get('maxDate')));

		return self::filterByLettering($cOperation, self::getLettering($eFinancialYear, $search->get('lettering')));

	}

	/**
	 * Pose sur chaque écriture `bookLettering`, ce que la colonne « Lettre » en montre à la date :
	 * - `state` : `LETTERED` si sa lettre est posée au plus tard ce jour-là, `PARTIAL` si elle porte
	 *   une lettre partielle, `UNLETTERED` sinon ;
	 * - `group` : la lettre et son groupe, tels que `ThirdPartyBalanceLib::describeLetterings()` les
	 *   décrit, NULL sans lettre ;
	 * - `isLate` : la lettre est posée après la date, ce que l'étoile dit ;
	 * - `eFinancialYear` : l'exercice où la lettre est posée, celui regardé ou le suivant ;
	 * - `isThirdPartyAccount` : l'écriture est sur un compte de tiers, que l'écran des comptes de
	 *   tiers sait ouvrir. Un FEC repris d'un cabinet lettre aussi d'autres comptes (467, 58...).
	 *
	 * Une écriture lettrée après la date est donc non lettrée à cette date, et garde sa lettre. Une
	 * écriture restée ouverte à la clôture n'a jamais de lettre dans son exercice : c'est son
	 * à-nouveau qui se lettre dans le suivant, et elle en reçoit la lettre, étoilée, par le compte,
	 * le tiers et la pièce qui les relient (`LetteringLib::getOpeningKey()`). Une écriture sans
	 * pièce ne se relie pas, comme pour le lettrage automatique.
	 *
	 * Une requête pour les groupes, une pour les à-nouveaux de l'exercice suivant, quel que soit le
	 * nombre de lignes.
	 */
	public static function attachLettering(\Collection $cOperation, \financialYear\FinancialYear $eFinancialYear, string $date): void {

		$isAccrual = $eFinancialYear->isAccrualEnabled();

		$cOperationLettered = new \Collection();
		$documents = [];

		foreach($cOperation as $eOperation) {

			$eOperation['bookLettering'] = [
				'state' => self::UNLETTERED,
				'group' => NULL,
				'isLate' => FALSE,
				'eFinancialYear' => $eFinancialYear,
				'isThirdPartyAccount' => \account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES),
			];

			if($isAccrual === FALSE) {
				continue;
			}

			if($eOperation['lettering'] !== NULL) {
				$cOperationLettered->append($eOperation);
			}

			if(self::acceptOpening($eOperation)) {
				$documents[] = $eOperation['document'];
			}

		}

		if($isAccrual === FALSE) {
			return;
		}

		$eFinancialYearNext = ($documents === []) ? new \financialYear\FinancialYear() : \financialYear\FinancialYearLib::getNextFinancialYear($eFinancialYear);
		$cOperationOpening = self::getOpeningsLettered($eFinancialYearNext, array_values(array_unique($documents)));

		$openings = [];

		foreach($cOperationOpening as $eOperationOpening) {
			$openings[LetteringLib::getOpeningKey($eOperationOpening)] = $eOperationOpening;
		}

		$described = ThirdPartyBalanceLib::describeLetterings($cOperationLettered) + ThirdPartyBalanceLib::describeLetterings($cOperationOpening);

		foreach($cOperation as $eOperation) {

			$key = self::acceptOpening($eOperation) ? LetteringLib::getOpeningKey($eOperation) : NULL;

			if($eOperation['letteredAt'] !== NULL) {

				$isLate = ($eOperation['letteredAt'] > $date);

				$eOperation['bookLettering']['state'] = $isLate ? self::UNLETTERED : self::LETTERED;
				$eOperation['bookLettering']['group'] = $described[ThirdPartyBalanceLib::getLetteringGroupKey($eOperation)];
				$eOperation['bookLettering']['isLate'] = $isLate;

			} else if($key !== NULL and array_key_exists($key, $openings)) {

				$eOperation['bookLettering']['group'] = $described[ThirdPartyBalanceLib::getLetteringGroupKey($openings[$key])];
				$eOperation['bookLettering']['isLate'] = TRUE;
				$eOperation['bookLettering']['eFinancialYear'] = $eFinancialYearNext;

			} else if($eOperation['lettering'] !== NULL) {

				$eOperation['bookLettering']['state'] = self::PARTIAL;
				$eOperation['bookLettering']['group'] = $described[ThirdPartyBalanceLib::getLetteringGroupKey($eOperation)];

			}

		}

	}

	/** Les écritures que la colonne laisse voir pour ce filtre de lettrage. */
	public static function filterByLettering(\Collection $cOperation, ?string $lettering): \Collection {

		if($lettering === NULL) {
			return $cOperation;
		}

		return $cOperation->find(fn(Operation $eOperation) => match($lettering) {
			self::LETTERED => $eOperation['bookLettering']['state'] === self::LETTERED,
			self::UNLETTERED => $eOperation['bookLettering']['state'] !== self::LETTERED,
			self::PARTIAL => $eOperation['bookLettering']['state'] === self::PARTIAL,
		});

	}

	/**
	 * Vrai si une ligne porte une lettre : la colonne « Lettre » ne s'affiche qu'à cette condition.
	 * Vide, elle ne dirait rien, et le grand livre déborde déjà sur un écran étroit.
	 */
	public static function hasLetter(\Collection $cOperation): bool {

		foreach($cOperation as $eOperation) {
			if($eOperation['bookLettering']['group'] !== NULL) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/** Vrai si une ligne de l'écran porte une étoile : le PDF n'écrit sa note qu'à cette condition. */
	public static function hasLate(\Collection $cOperation): bool {

		foreach($cOperation as $eOperation) {
			if($eOperation['bookLettering']['isLate']) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/**
	 * Le grand livre se termine par son solde, sauf quand un compte le filtre. La page pose le compte à ''
	 * quand aucun ne filtre.
	 */
	public static function hasBalance(\Search $search): bool {
		return ($search->isFiltered('accountLabel') === FALSE);
	}

	/**
	 * Les valeurs les plus larges de chaque colonne d'une page du grand livre (`paginate()`). Dans une page
	 * confinée (`prepareChunks()`), l'écran pose chaque compte dans sa propre grille, qu'il ne met en page
	 * qu'à l'approche de l'écran : ses colonnes ne peuvent donc pas se régler sur le contenu des autres comptes.
	 * Ces valeurs, rendues sans hauteur dans chaque compte, donnent à tous la même largeur.
	 *
	 * Un montant s'élargit d'un chiffre à l'autre, et le signe moins s'ajoute à un nombre de chiffres égal :
	 * les chiffres des polices du tableau ont une même largeur. Une pièce ou une lettre n'a pas de largeur
	 * que le nombre de ses caractères suffise à classer : les cinq plus longues sont gardées.
	 */
	public static function getWidest(array $book, bool $withLettering): array {

		$widest = fn(array $values): ?float => array_reduce($values, fn(?float $carry, float $value) => ($carry === NULL or self::getWidth($value) > self::getWidth($carry)) ? $value : $carry);

		$operations = array_merge(...array_column($book['accounts'], 'operations'));

		$documents = array_unique(array_filter(array_column($operations, 'document'), fn($document) => $document !== NULL));
		usort($documents, fn(string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

		$operation = [
			'document' => $documents[0] ?? NULL,
			'description' => '',
			'thirdParty' => NULL,
			'thirdPartyName' => NULL,
			'debit' => $widest(array_filter(array_column($operations, 'debit'), fn($value) => $value !== NULL)),
			'credit' => $widest(array_filter(array_column($operations, 'credit'), fn($value) => $value !== NULL)),
			'balance' => $widest(array_column($operations, 'balance')),
		] + $operations[0];

		$operationsLettering = [];

		if($withLettering) {

			foreach($operations as $operationLettered) {

				if($operationLettered['lettering']['group'] !== NULL) {
					$operationsLettering[self::getLetteringText($operationLettered)] = $operationLettered;
				}

			}

			$operationsLettering = array_values($operationsLettering);
			usort($operationsLettering, fn(array $a, array $b) => mb_strlen(self::getLetteringText($b)) <=> mb_strlen(self::getLetteringText($a)));

		}

		return [
			// La colonne du montant, au téléphone, montre le débit ou le crédit en négatif.
			'operations' => [
				$operation,
				['debit' => NULL] + $operation,
			],
			'documents' => array_slice($documents, 0, 5),
			'operationsLettering' => array_slice($operationsLettering, 0, 5),
			// Le solde du livre s'écrit dans les colonnes des totaux de compte, au débit ou au crédit.
			'debit' => $widest([...array_column($book['accounts'], 'debit'), abs($book['balance'])]),
			'credit' => $widest([...array_column($book['accounts'], 'credit'), abs($book['balance'])]),
			'balance' => $widest([...array_column($book['accounts'], 'balance'), $book['balance']]),
		];

	}

	/**
	 * Les écritures d'un compte du grand livre en tranches de `CHUNK` au plus, que l'écran pose chacune dans
	 * sa grille (`BookUi::getBookBody()`). Dans une page confinée (`prepareChunks()`), le navigateur met en page
	 * une grille entière quand elle approche de l'écran, et de nouveau quand elle y revient : un compte de
	 * 1 361 écritures en une seule grille bloquait la page de 1 à 2,2 s à chaque passage, une grille de 100
	 * écritures se met en page en 13 ms (mesuré le 2026-12-04).
	 */
	public static function chunk(array $operations): array {
		return array_chunk($operations, self::CHUNK);
	}

	/**
	 * La page `$page` du grand livre (`OperationLib::groupForBook()`), en comptes entiers : un compte rejoint
	 * la page en cours s'il ne lui fait pas dépasser `MAX_BY_PAGE` écritures, sinon il ouvre la suivante, et
	 * une page vide le prend quelle que soit sa taille. Un compte plus long que `MAX_BY_PAGE` occupe donc seul
	 * sa page. Une page hors du livre ramène à la première ou à la dernière.
	 *
	 * Le livre de la page garde le débit, le crédit et le solde du livre entier, que son solde (`hasBalance()`)
	 * montre à la fin de la dernière page seulement.
	 */
	public static function paginate(array $book, int $page): array {

		$pages = [];
		$operations = 0;

		foreach($book['accounts'] as $account) {

			$count = count($account['operations']);

			if($pages === [] or ($operations > 0 and $operations + $count > self::MAX_BY_PAGE)) {
				$pages[] = [];
				$operations = 0;
			}

			$pages[array_key_last($pages)][] = $account;
			$operations += $count;

		}

		$nPage = max(1, count($pages));
		$page = min(max(0, $page), $nPage - 1);

		// Un livre sans compte n'a aucune page à lire : sa page unique est vide.
		$book['accounts'] = $pages[$page] ?? [];
		$book['page'] = $page;
		$book['nPage'] = $nPage;
		$book['hasBalance'] = ($book['hasBalance'] and $page === $nPage - 1);

		return $book;

	}

	/**
	 * Coupe chaque compte d'une page du grand livre (`paginate()`) en tranches (`chunk()`), que l'écran pose
	 * chacune dans sa grille (`BookUi::getBookBody()`), et dit si la page se confine.
	 *
	 * Une page confinée ne met en page que les tranches proches de l'écran (`content-visibility`, journal.css).
	 * Une tranche qui n'est pas mise en page n'est pas peinte non plus : après un saut de la barre de
	 * défilement, l'écran reste blanc le temps qu'elle le soit, et la page grandit ou rétrécit d'autant que
	 * son estimation était fausse. Sous le seuil, la page se met donc en page et se peint en entier.
	 */
	public static function prepareChunks(array $book): array {

		$operations = array_sum(array_map(fn(array $account) => count($account['operations']), $book['accounts']));

		$book['confined'] = ($operations >= self::CONFINED);

		foreach($book['accounts'] as $key => $account) {
			$book['accounts'][$key]['chunks'] = self::chunk($account['operations']);
		}

		return $book;

	}

	private static function getWidth(float $value): int {
		return strlen(number_format(abs($value), 2, '', '')) * 2 + ($value < 0 ? 1 : 0);
	}

	private static function getLetteringText(array $operation): string {
		return $operation['lettering']['group']['lettering'].($operation['lettering']['isLate'] ? '*' : '');
	}

	/**
	 * Une écriture que son à-nouveau peut avoir reportée : sans aucune lettre, sur un compte de tiers,
	 * avec une pièce. Une lettre partielle reste celle de l'exercice regardé, même si l'à-nouveau de la
	 * même pièce est soldé dans le suivant : à la date, l'écriture était partiellement lettrée.
	 */
	private static function acceptOpening(Operation $eOperation): bool {

		return (
			$eOperation['lettering'] === NULL and
			$eOperation['document'] !== NULL and
			$eOperation['bookLettering']['isThirdPartyAccount']
		);

	}

	/** Les à-nouveaux lettrés de l'exercice suivant qui reportent une de ces pièces. */
	private static function getOpeningsLettered(\financialYear\FinancialYear $eFinancialYearNext, array $documents): \Collection {

		if(
			$documents === [] or
			$eFinancialYearNext->empty() or
			$eFinancialYearNext->isAccrualEnabled() === FALSE
		) {
			return new \Collection();
		}

		return Operation::model()
			->select(['id', 'accountLabel', 'document', 'amount', 'type', 'lettering', 'letteredAt', 'financialYear', 'thirdParty' => ['name']])
			->whereFinancialYear($eFinancialYearNext)
			->whereIsOpening(TRUE)
			->where('letteredAt IS NOT NULL')
			->whereDocument('IN', $documents)
			->where(ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES))
			->getCollection();

	}

}
?>
