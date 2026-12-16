<?php
namespace invoicing;

Class LineLib extends LineCrud {

	public static function getPropertiesUpdate(?string $origin = NULL): array {

		return ['accountNumber'];

	}

	public static function delegateByInvoicing(): LineModel {

		return Line::model()
			->select(Line::getSelection() + [
				'cLineShare' => LineShareLib::delegateByLine(),
			])
			->sort(['id' => SORT_ASC])
			->delegateCollection('invoicing', 'id');

	}

	public static function createIgnore(Line $e): void {

		Line::model()
			->option('add-ignore')
			->insert($e);

	}

	/**
	 * Le compte que la structure a déjà donné au même article du même fournisseur, sur ses autres factures
	 * d'achat (lot compte-historique, besoin validé le 2026-12-10). L'article est la clé du libellé
	 * (`\company\DictionaryItemLib::getItemKey()`), le fournisseur son SIREN : deux tiers du même SIREN sont
	 * le même fournisseur, et une ligne sans SIREN n'a pas d'historique.
	 *
	 * L'historique ne retient que les comptes posés ou confirmés par la structure (`accountNumberHistory`
	 * NULL) : un compte recopié par l'historique ne compterait pas un choix de plus. Un avoir n'en fait pas
	 * partie, une ligne de groupe ou d'information non plus (`Line::isAccountable()`).
	 *
	 * @param $cInvoicing les factures, avec leur rôle, leur type, leur profil, leur date, leur vendeur et
	 *   leurs lignes (`getHistorySelection()`)
	 * @param $withMarked les lignes dont le compte vient de l'historique se recalculent aussi
	 *   (`updateCouplesByHistory()`)
	 * @return array<int, array<string, int>> pour chaque ligne sans compte qui en a un historique, chaque
	 *   compte avec le nombre des autres factures qui le portent, du plus porté au moins porté
	 */
	public static function getHistory(\Collection $cInvoicing, bool $withMarked = FALSE): array {

		$targets = [];

		foreach($cInvoicing as $eInvoicing) {

			if($eInvoicing->isBuyer() === FALSE or $eInvoicing['seller']->empty()) {
				continue;
			}

			foreach($eInvoicing['cLine'] as $eLine) {

				if(
					($eLine['accountNumber'] === NULL or ($withMarked and $eLine['accountNumberHistory'] !== NULL)) and
					$eLine->isAccountable() and
					$eLine->isZero() === FALSE and
					$eInvoicing['profile'] !== Invoicing::DEPOSIT
				) {
					$targets[] = [$eInvoicing, $eLine];
				}

			}

		}

		if($targets === []) {
			return [];
		}

		$sirens = self::getSirens();

		$couples = [];

		foreach($targets as $key => [$eInvoicing, $eLine]) {

			$couple = self::getHistoryCouple($sirens[$eInvoicing['seller']['id']] ?? NULL, $eLine['name']);

			if($couple === NULL) {
				unset($targets[$key]);
			} else {
				$couples[$eLine['id']] = $couple;
			}

		}

		if($targets === []) {
			return [];
		}

		$accounts = self::getHistoryAccounts($sirens, array_unique(array_map(fn(string $couple) => explode('|', $couple)[0], $couples)));

		$history = [];

		foreach($targets as [$eInvoicing, $eLine]) {

			$counts = [];

			foreach($accounts[$couples[$eLine['id']]] ?? [] as $accountNumber => $invoicings) {

				unset($invoicings[$eInvoicing['id']]);

				if($invoicings !== []) {
					$counts[(string)$accountNumber] = count($invoicings);
				}

			}

			if($counts !== []) {
				arsort($counts);
				$history[$eLine['id']] = $counts;
			}

		}

		return $history;

	}

	/** Ce que `getHistory()` lit d'une facture, pour la passer telle quelle à la réception comme au script. */
	public static function getHistorySelection(): array {

		return array_merge(Line::getInvoicingSelectionForAccountNumber(), [
			'id', 'type', 'direction', 'seller',
			'cLine' => Line::model()
				->select(['id', 'invoicing', 'subtype', 'name', 'netPriceExcludingVat', 'accountNumber', 'accountNumberHistory'])
				->sort(['id' => SORT_ASC])
				->delegateCollection('invoicing', 'id'),
		]);

	}

	/**
	 * Les lignes que l'historique remplit : un seul compte dans l'historique, et ce compte ouvert dans le plan
	 * de l'exercice de la facture. Rien ne s'écrit sur des comptes divergents, sur un compte que le plan n'a
	 * plus ou a fermé, sur une immobilisation, dont le bien et les parts de frais se décident sur la ligne
	 * (PCG 213-8), ni sur une ligne répartie, frais ou bien, pour la même raison, ni sur un avoir, qu'un retour
	 * crédite au compte d'achat et une remise au 609, 619 ou 629 selon la charge. Ce qui ne s'écrit pas se
	 * propose sur la fiche (`fillHistoryChoices()`).
	 *
	 * Rien ne s'écrit ici : les lignes rendues portent le compte et la marque, que `updateByHistory()` écrit et
	 * que le script de reprise liste d'abord.
	 */
	public static function getHistoryLines(\structure\Structure $eStructure, \Collection $cInvoicing, bool $withMarked = FALSE): \Collection {

		$history = self::getHistory($cInvoicing, $withMarked);

		$cLine = new \Collection();

		if($history === []) {
			return $cLine;
		}

		foreach($cInvoicing as $eInvoicing) {

			if($eInvoicing->isCreditNote()) {
				continue;
			}

			// La ligne juge son compte sur sa facture chargée, avec sa date et ses règlements
			$eInvoicing['cLine']->setColumn('invoicing', $eInvoicing);

			foreach($eInvoicing['cLine'] as $eLine) {

				$counts = $history[$eLine['id']] ?? [];

				if(count($counts) !== 1) {
					continue;
				}

				$accountNumber = (string)array_key_first($counts);

				if(
					\asset\AssetLib::isAsset($accountNumber) or
					self::acceptHistoryAccount($eStructure, $eLine, $accountNumber) === FALSE
				) {
					continue;
				}

				$cLine[$eLine['id']] = new Line([
					'id' => $eLine['id'],
					'invoicing' => $eInvoicing,
					'accountNumber' => $accountNumber,
					'accountNumberHistory' => $counts[$accountNumber],
				]);

			}

		}

		if($cLine->empty()) {
			return $cLine;
		}

		$lineIdsShared = self::getLineIdsShared($cLine->getIds());

		return $cLine->find(fn(Line $eLine) => in_array($eLine['id'], $lineIdsShared, TRUE) === FALSE);

	}

	/**
	 * Le compte de l'historique écrit sur les lignes reçues, à la réception d'une facture d'achat
	 * (`\pdp\SuperpdpSynchronizerLib::afterSynchronize()`) et par le script de reprise des lignes déjà
	 * reçues (`invoicing/configure/compteHistorique`).
	 *
	 * L'écriture ne passe pas par update() : elle n'apprend rien au dictionnaire, l'historique étant déjà le
	 * choix de la structure, qu'un second apprentissage compterait deux fois au vote du parc (R17). Elle ne
	 * synchronise aucune part de frais : ni une immobilisation ni une ligne répartie ne s'écrivent ici. La marque
	 * `accountNumberHistory` dit d'où vient le compte, jusqu'à ce que la structure l'écrive elle-même.
	 */
	public static function updateByHistory(\structure\Structure $eStructure, \Collection $cInvoicing): \Collection {

		$cLine = self::getHistoryLines($eStructure, $cInvoicing);

		if($cLine->empty()) {
			return $cLine;
		}

		Line::model()->beginTransaction();

		try {

			foreach($cLine as $eLine) {

				// La garde sur le compte vide tient la ligne qu'une écriture de la structure aurait remplie entre
				// la lecture et l'écriture : son choix l'emporte
				Line::model()
					->whereAccountNumber(NULL)
					->update($eLine, $eLine->extracts(['accountNumber', 'accountNumberHistory']));

			}

		} catch(\Throwable $exception) {

			Line::model()->rollBack();

			throw $exception;

		}

		Line::model()->commit();

		return $cLine;

	}

	/**
	 * Le compte que la structure écrit ou retire sur une ligne d'achat change l'historique de son couple
	 * vendeur + article (lot compte-historique-recalcul, besoin validé le 2026-12-10). Les autres lignes du
	 * couple qui n'ont pas de compte de la structure le suivent, dans la transaction de l'écriture : un
	 * historique unanime y écrit son compte et son nombre de factures ; sinon, une ligne dont le compte venait
	 * de l'historique le perd et repasse « à définir », avec les comptes au choix sur la fiche
	 * (`fillHistoryChoices()`), et une ligne sans compte reste sans compte.
	 *
	 * Les lignes écrites ne se recalculent pas : la structure vient d'en décider. Une facture dont une écriture
	 * existe ne bouge plus, son compte ferait diverger la ligne de l'écriture passée : pièce importée à
	 * l'engagement, règlement importé ou passé au cahier de caisse (les signes que lit
	 * `\preaccounting\FecLib::acceptAccrualDocument()`), charge constatée à la clôture de son exercice, que ses
	 * règlements ne font plus que solder (`isHistoryAccrued()`). Une ligne répartie, frais ou bien, garde aussi
	 * son compte : sans elle, aucune part ne dépend du recalcul, qui n'a rien à synchroniser.
	 *
	 * L'écriture ne passe pas par update() : elle n'apprend rien, l'historique étant déjà le choix de la
	 * structure, et ne relance pas le recalcul.
	 */
	private static function updateCouplesByHistory(\Collection $cLineWritten): void {

		$cLineWritten = Line::model()
			->select(['id', 'subtype', 'name', 'invoicing' => ['type', 'direction', 'seller']])
			->whereId('IN', $cLineWritten->getIds())
			->getCollection(index: 'id')
			->find(fn(Line $eLine) => (
				$eLine['invoicing']->isBuyer() and
				$eLine['invoicing']->isCreditNote() === FALSE and
				$eLine['invoicing']['seller']->notEmpty() and
				$eLine->isAccountable()
			));

		if($cLineWritten->empty()) {
			return;
		}

		$sirens = self::getSirens();

		$couples = [];

		foreach($cLineWritten as $eLine) {

			$couple = self::getHistoryCouple($sirens[$eLine['invoicing']['seller']['id']] ?? NULL, $eLine['name']);

			if($couple !== NULL) {
				$couples[] = $couple;
			}

		}

		if($couples === []) {
			return;
		}

		$sirensWritten = array_map(fn(string $couple) => explode('|', $couple)[0], $couples);
		$sellers = array_keys(array_filter($sirens, fn(string $siren) => in_array($siren, $sirensWritten, TRUE)));

		$cInvoicing = Invoicing::model()
			->select(array_merge(self::getHistorySelection(), ['accountingHash', 'pdpStatus']))
			->whereSeller('IN', $sellers)
			->whereAccountingHash(NULL)
			->getCollection(index: 'id')
			->find(fn(Invoicing $eInvoicing) => $eInvoicing->isBuyer() and $eInvoicing->isCreditNote() === FALSE);

		foreach($cInvoicing as $eInvoicing) {

			$eInvoicing['cLine'] = $eInvoicing['cLine']->find(fn(Line $eLine) => (
				($eLine['accountNumber'] === NULL or $eLine['accountNumberHistory'] !== NULL) and
				$cLineWritten->offsetExists($eLine['id']) === FALSE and
				in_array(self::getHistoryCouple($sirens[$eInvoicing['seller']['id']], $eLine['name']), $couples, TRUE)
			));

		}

		$cInvoicing = $cInvoicing->find(fn(Invoicing $eInvoicing) => $eInvoicing['cLine']->notEmpty());

		if($cInvoicing->empty()) {
			return;
		}

		$lineIds = [];

		foreach($cInvoicing as $eInvoicing) {
			$lineIds = array_merge($lineIds, $eInvoicing['cLine']->getIds());
		}

		$invoicingsImported = \payment\Payment::model()
			->select(['invoicing'])
			->whereStructure(\structure\Structure::getConnected())
			->whereInvoicing('IN', $cInvoicing->getIds())
			->or(
				fn() => $this->whereAccountingHash('!=', NULL),
				fn() => $this->whereCash('!=', NULL)
			)
			->getColumn('invoicing')
			->getIds();

		$cInvoicing = $cInvoicing->find(fn(Invoicing $eInvoicing) => (
			in_array($eInvoicing['id'], $invoicingsImported, TRUE) === FALSE and
			self::isHistoryAccrued($eInvoicing) === FALSE
		));

		// Une ligne répartie garde son compte, que `getHistoryLines()` n'écrit pas non plus : sans ce tri, le
		// recalcul viderait la suggestion d'une ligne de frais répartie, que l'historique ne lui rend plus
		$lineIdsShared = self::getLineIdsShared($lineIds);

		foreach($cInvoicing as $eInvoicing) {
			$eInvoicing['cLine'] = $eInvoicing['cLine']->find(fn(Line $eLine) => in_array($eLine['id'], $lineIdsShared, TRUE) === FALSE);
		}

		$cLineHistory = self::getHistoryLines(\structure\Structure::getConnected(), $cInvoicing, withMarked: TRUE);

		foreach($cInvoicing as $eInvoicing) {

			foreach($eInvoicing['cLine'] as $eLine) {

				if($cLineHistory->offsetExists($eLine['id'])) {

					$eLineHistory = $cLineHistory[$eLine['id']];

					if(
						$eLineHistory['accountNumber'] === $eLine['accountNumber'] and
						$eLineHistory['accountNumberHistory'] === $eLine['accountNumberHistory']
					) {
						continue;
					}

				} else if($eLine['accountNumberHistory'] !== NULL) {

					$eLineHistory = new Line([
						'id' => $eLine['id'],
						'accountNumber' => NULL,
						'accountNumberHistory' => NULL,
					]);

				} else {
					continue;
				}

				// La garde tient la ligne qu'une écriture de la structure aurait prise entre la lecture et
				// l'écriture : son choix l'emporte
				Line::model()
					->or(
						fn() => $this->whereAccountNumber(NULL),
						fn() => $this->whereAccountNumberHistory('!=', NULL)
					)
					->update($eLineHistory, $eLineHistory->extracts(['accountNumber', 'accountNumberHistory']));

			}

		}

	}

	/**
	 * Les lignes qui portent une part de frais ou en reçoivent une, parmi celles données. La part qui entre dans
	 * la valeur d'un bien se décide sur la ligne (PCG 213-8), comme une immobilisation : l'historique n'écrit
	 * ni ne retire le compte d'une ligne répartie, qu'un compte de charge laisserait rattachée à une part qui
	 * ne tient plus (`LineShareLib::synchronizeAccount()`).
	 *
	 * @return int[]
	 */
	private static function getLineIdsShared(array $lineIds): array {

		$cLineShare = LineShare::model()
			->select(['line', 'lineAsset'])
			->or(
				fn() => $this->whereLine('IN', $lineIds),
				fn() => $this->whereLineAsset('IN', $lineIds)
			)
			->getCollection();

		return array_merge(
			$cLineShare->getColumnCollection('line')->getIds(),
			$cLineShare->getColumnCollection('lineAsset')->getIds()
		);

	}

	/**
	 * La charge de la facture est-elle déjà écrite par la clôture de son exercice ? Ses règlements soldent alors
	 * la dette constatée et ne lisent plus le compte de la ligne (`\preaccounting\FecLib::acceptSettlement()`).
	 * Une facture d'un exercice clos sans constatation reste recalculée : son règlement s'importe dans
	 * l'exercice ouvert et y porte la charge au compte de la ligne. Une constatation ne naît qu'à la clôture,
	 * donc un exercice ouvert s'écarte sans lire les traces, une requête par facture.
	 */
	private static function isHistoryAccrued(Invoicing $eInvoicing): bool {

		if($eInvoicing['date'] === NULL) {
			return FALSE;
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($eInvoicing['date'], new \Collection());

		if($eFinancialYear->empty() or $eFinancialYear->acceptAdd()) {
			return FALSE;
		}

		return \preaccounting\FecLib::isAccruedAtClosing($eInvoicing);

	}

	/**
	 * Les comptes de l'historique que la fiche propose au choix sous une ligne sans compte, `historyChoices`
	 * sur chaque ligne de la facture : des comptes divergents, une immobilisation, un avoir. Seuls les comptes
	 * ouverts dans le plan de l'exercice de la facture se proposent. Rien ne s'écrit : un compte choisi passe
	 * par la route du panneau, comme un compte saisi.
	 */
	public static function fillHistoryChoices(\structure\Structure $eStructure, Invoicing $eInvoicing): void {

		$history = self::getHistory(new \Collection([$eInvoicing['id'] => $eInvoicing]));

		$eInvoicing['cLine']->setColumn('invoicing', $eInvoicing);

		foreach($eInvoicing['cLine'] as $eLine) {

			$eLine['historyChoices'] = array_filter(
				$history[$eLine['id']] ?? [],
				fn(string $accountNumber) => self::acceptHistoryAccount($eStructure, $eLine, $accountNumber),
				ARRAY_FILTER_USE_KEY
			);

		}

	}

	/**
	 * Le compte de l'historique vaut-il pour cette ligne, comme le panneau et la fiche l'accepteraient : la ligne
	 * reçoit un compte dans le régime de sa facture (`Line::acceptAccountNumberByPayments()`, qui écarte une
	 * facture tenue au livre des recettes par sa date et ses règlements), la répartition des ventes ne le refuse
	 * pas (`SaleBreakdownLib::isRefusedForConnected()`, l'étape `breakdown` de `build()`), et le plan de
	 * l'exercice de la facture l'ouvre.
	 */
	private static function acceptHistoryAccount(\structure\Structure $eStructure, Line $eLine, string $accountNumber): bool {

		if(
			$eLine->acceptAccountNumberByPayments() === FALSE or
			\account\SaleBreakdownLib::isRefusedForConnected($accountNumber)
		) {
			return FALSE;
		}

		return self::isHistoryOpened($eStructure, $eLine['invoicing'], $accountNumber);

	}

	/** Le compte est-il ouvert dans le plan de l'exercice de la facture, celui de sa date, à défaut le dernier. */
	private static function isHistoryOpened(\structure\Structure $eStructure, Invoicing $eInvoicing, string $accountNumber): bool {

		$eFinancialYear = ($eInvoicing['date'] === NULL)
			? \financialYear\FinancialYearLib::getLastFinancialYear()
			: \financialYear\FinancialYearLib::getFinancialYearForDateOrLast($eInvoicing['date']);

		if($eFinancialYear->empty()) {
			return FALSE;
		}

		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

		return (
			$cAccount->offsetExists($accountNumber) and
			$cAccount[$accountNumber]['status'] === \account\Account::ACTIVE
		);

	}

	/**
	 * Le SIREN de chaque tiers qui en a un, par id de tiers, ramené à ses neuf chiffres. Le même SIREN s'écrit sous
	 * plusieurs graphies (espaces, SIRET complet) : il ne se compare qu'une fois ramené, donc en PHP et non par un
	 * filtre SQL, et une seule lecture sert aux vendeurs des factures reçues comme à ceux de l'historique.
	 */
	private static function getSirens(): array {

		$sirens = [];

		foreach(\thirdParty\ThirdParty::model()
			->select(['id', 'siren'])
			->whereSiren('!=', NULL)
			->getCollection() as $eThirdParty) {
			$sirens[$eThirdParty['id']] = \company\DictionaryItemLib::getSiren($eThirdParty['siren']);
		}

		return $sirens;

	}

	/** La clé `siren|article` d'une ligne, NULL sans SIREN de neuf chiffres ou sans article lisible. */
	private static function getHistoryCouple(?string $siren, string $name): ?string {

		if($siren === NULL or strlen($siren) !== 9) {
			return NULL;
		}

		$itemKey = \company\DictionaryItemLib::getItemKey($name);

		return ($itemKey === '') ? NULL : $siren.'|'.$itemKey;

	}

	/**
	 * Les comptes posés ou confirmés par la structure sur les lignes d'achat de ces fournisseurs, par couple
	 * puis par compte, avec les factures qui les portent.
	 *
	 * @param $sirensByThirdParty le SIREN de chaque tiers (`getSirens()`)
	 * @param $sirens les SIREN des fournisseurs à lire
	 * @return array<string, array<string, array<int, true>>>
	 */
	private static function getHistoryAccounts(array $sirensByThirdParty, array $sirens): array {

		$sellers = array_filter($sirensByThirdParty, fn(string $siren) => in_array($siren, $sirens, TRUE));

		if($sellers === []) {
			return [];
		}

		$cInvoicing = Invoicing::model()
			->select(['id', 'type', 'direction', 'seller'])
			->whereSeller('IN', array_keys($sellers))
			->getCollection(index: 'id')
			->find(fn(Invoicing $eInvoicing) => $eInvoicing->isBuyer() and $eInvoicing->isCreditNote() === FALSE);

		if($cInvoicing->empty()) {
			return [];
		}

		$cLine = Line::model()
			->select(['id', 'invoicing', 'subtype', 'name', 'accountNumber'])
			->whereInvoicing('IN', $cInvoicing->getIds())
			->whereAccountNumber('!=', NULL)
			->whereAccountNumberHistory(NULL)
			->getCollection();

		$accounts = [];

		foreach($cLine as $eLine) {

			if($eLine->isAccountable() === FALSE) {
				continue;
			}

			$eInvoicing = $cInvoicing[$eLine['invoicing']['id']];
			$couple = self::getHistoryCouple($sellers[$eInvoicing['seller']['id']], $eLine['name']);

			if($couple !== NULL) {
				$accounts[$couple][$eLine['accountNumber']][$eInvoicing['id']] = TRUE;
			}

		}

		return $accounts;

	}

	/**
	 * Le geste sur une ligne d'achat apprend la nature de l'article (R15) : la structure la retrouve à sa
	 * ligne suivante, et sa voix compte pour la nature du parc (R17). Accepter apprend comme corriger
	 * (R16).
	 *
	 * Un compte choisi à la main parmi ceux de la nature, cliqué sous le champ par exemple, confirme la
	 * nature et ne lui apprend aucun compte (R16). Un compte choisi hors d'eux vaut pour cette nature chez
	 * la structure (R18). Une acceptation pose aussi le compte proposé, ce qui la distingue d'un choix.
	 *
	 * Ce que l'écran montrait se relit dans le dictionnaire, que l'écriture de la ligne ne touche pas : il
	 * dit encore la nature d'avant le geste.
	 *
	 * Un compte corrigé seul, depuis le panneau ou le détail d'une facture, ne dit rien de la nature : il
	 * s'apprend pour celle que la structure retient aujourd'hui, et non pour celle qu'un geste plus ancien a
	 * écrite sur la ligne (décidé le 2026-11-03). Sans nature retenue, la ligne fournit la sienne.
	 */
	private static function learnNature(\Collection $cLine, Line $e, array $properties): void {

		$hasNature = in_array('dictionaryNature', $properties);
		$hasAccountChosen = (
			in_array('accountNumber', $properties) and
			in_array('proposedAccountNumber', $properties) === FALSE
		);

		if($hasNature === FALSE and $hasAccountChosen === FALSE) {
			return;
		}

		$eStructure = \structure\Structure::getConnected();

		$accountsSynchronized = [];

		foreach(self::getDictionaryItems($eStructure, $cLine) as ['eLine' => $eLine, 'nature' => $nature, 'plan' => $plan, 'legalCategory' => $legalCategory]) {

			if($hasNature) {
				$natureAfter = $e['dictionaryNature'];
			} else if($nature['origin'] === \company\NatureLib::LOCAL) {
				$natureAfter = $nature['nature'];
			} else {
				$natureAfter = $eLine['dictionaryNature'];
			}

			if($natureAfter === NULL) {
				continue;
			}

			$hasAccountLearned = (
				$hasAccountChosen and
				in_array($e['accountNumber'], \company\NatureLib::getAccounts($natureAfter, $plan, $legalCategory), TRUE) === FALSE
			);

			// La structure retient déjà cette nature : un second clic, ou la même nature sur une autre
			// facture, ne lui apprend rien, et elle ne compte qu'une fois pour l'article (CL-22). Un compte
			// appris pour elle n'écrit que l'historique : ni la nature retenue ni le vote du parc ne changent.
			$isRetainedKept = (
				$nature['origin'] === \company\NatureLib::LOCAL and
				$natureAfter === $nature['nature']
			);

			if($hasAccountLearned === FALSE and $isRetainedKept) {
				continue;
			}

			if($hasAccountLearned) {

				$action = \company\DictionaryItemHistory::ACCOUNT;

				if(isset($accountsSynchronized[$natureAfter]) === FALSE) {
					\company\NatureAccountLib::synchronizeAccount($eStructure, $natureAfter, $e['accountNumber']);
					$accountsSynchronized[$natureAfter] = TRUE;
				}

			} else if($natureAfter !== $nature['nature']) {
				$action = \company\DictionaryItemHistory::NATURE;
			} else {
				$action = \company\DictionaryItemHistory::ACCEPT;
			}

			// Un compte choisi se compare à celui que l'acceptation avait posé, que la ligne garde dans sa
			// proposition : le choix ne l'écrit pas, et c'est ce qui le distingue d'une acceptation
			if($hasAccountChosen) {
				$accountNumberProposed = $eLine['proposedAccountNumber'];
			} else {
				$accountNumberProposed = in_array('proposedAccountNumber', $properties) ? $e['proposedAccountNumber'] : NULL;
			}

			$eDictionaryItemHistory = new \company\DictionaryItemHistory([
				'item' => $nature['eDictionaryItem'],
				'structure' => $eStructure,
				'plan' => $plan,
				'action' => $action,
				'natureOrigin' => self::getNatureOrigin($nature),
				'natureBefore' => $nature['nature'],
				'natureAfter' => $natureAfter,
				'accountNumberProposed' => $accountNumberProposed,
				'accountNumber' => in_array('accountNumber', $properties) ? $e['accountNumber'] : $eLine['accountNumber'],
			]);

			if($isRetainedKept) {
				\company\DictionaryItemHistoryLib::create($eDictionaryItemHistory);
			} else {
				\company\DictionaryItemLib::learn($eDictionaryItemHistory);
			}

		}

	}

	/**
	 * D'où venait la nature que l'écran montrait. Sans nature montrée, plusieurs natures proposées disent un
	 * choix entre les réponses des modèles, et aucune un choix de l'utilisateur seul.
	 */
	private static function getNatureOrigin(array $nature): string {

		if($nature['origin'] === NULL) {
			return ($nature['natures'] === []) ? \company\DictionaryItemHistory::USER : \company\DictionaryItemHistory::MODELS;
		}

		return match($nature['origin']) {
			\company\NatureLib::LOCAL => \company\DictionaryItemHistory::LOCAL,
			\company\NatureLib::DECIDED => \company\DictionaryItemHistory::DECIDED,
			\company\NatureLib::SHARED => \company\DictionaryItemHistory::SHARED,
			\company\NatureLib::MODELS => \company\DictionaryItemHistory::MODELS,
		};

	}

	/**
	 * Chaque article des lignes, avec la première de ses lignes, ce que le dictionnaire en dit, et le plan et
	 * la forme juridique dans lesquels le geste se juge. Vide hors de la bêta des natures. Une structure écartée
	 * du parc (décor, démonstration, formation) apprend pour elle-même : c'est le vote du parc qui l'ignore
	 * (`DictionaryItemLib::synchronizeShared()`). Une ligne sans article (facture émise, vendeur sans SIREN,
	 * CL-28) ou dont l'article n'est pas encore au dictionnaire est passée.
	 *
	 * Le plan et la forme sont ceux de l'exercice qui contient la facture, ouvert ou clos, sinon du dernier
	 * exercice : le geste est un avis sur l'article, qui vaut quel que soit l'exercice (décidé le 2026-11-03),
	 * et seule une structure sans exercice n'apprend rien. La forme de la structure aujourd'hui ne se lit pas :
	 * après un changement de forme, le 108 choisi pour un achat d'un exercice en entreprise individuelle
	 * (PCG, art. 1211-10) est un compte de la nature, et ne s'apprend pas. Un article dont les lignes viennent
	 * de factures de deux exercices prend le plan et la forme de sa première ligne.
	 *
	 * @return array<string, array{eLine: Line, nature: array, plan: string, legalCategory: int}>
	 */
	private static function getDictionaryItems(\structure\Structure $eStructure, \Collection $cLine): array {

		if(\company\CompanySetting::isNatureActive($eStructure) === FALSE) {
			return [];
		}

		$cLine->expects(['invoicing', 'name', 'accountNumber', 'proposedAccountNumber', 'dictionaryNature']);

		$cInvoicing = Invoicing::model()
			->select(['id', 'direction', 'type', 'date', 'seller' => ['id', 'siren']])
			->whereId('IN', $cLine->getColumnCollection('invoicing')->getIds())
			->getCollection(index: 'id');

		$lines = [];
		$financialYears = [];

		foreach($cLine as $eLine) {

			$eInvoicing = $cInvoicing[$eLine['invoicing']['id']];

			$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDateOrLast($eInvoicing['date']);

			if($eFinancialYear->empty()) {
				continue;
			}

			$couple = \company\NatureLib::getCouple($eInvoicing, $eLine);

			if($couple !== NULL and isset($lines[$couple]) === FALSE) {
				$lines[$couple] = $eLine;
				$financialYears[$couple] = $eFinancialYear;
			}

		}

		if($lines === []) {
			return [];
		}

		$items = [];

		foreach(\company\NatureLib::getNatures($eStructure, array_keys($lines)) as $couple => $nature) {

			if($nature['eDictionaryItem']->notEmpty()) {
				$items[$couple] = ['eLine' => $lines[$couple], 'nature' => $nature, 'plan' => $financialYears[$couple]['plan'], 'legalCategory' => $financialYears[$couple]['legalCategory']];
			}

		}

		return $items;

	}

	/**
	 * Un compte vidé n'efface pas celui de la ligne.
	 *
	 * ⚠️ `build()` ramène une chaîne vide à NULL, et « champ non posté » a exactement la même forme
	 * (`framework/core/Data.php:1795`) : un champ effacé écrivait NULL sur tout le lot du couple, en 200.
	 * Le retrait voulu a sa propre méthode, removeAccountNumber().
	 *
	 * Dans le Lib et non dans les pages : quatre chemins écrivent, une garde de page n'en couvre que le
	 * sien.
	 */
	private static function checkAccountNumber(Line $e, array $properties): void {

		if(in_array('accountNumber', $properties) === FALSE or $e['accountNumber'] !== NULL) {
			return;
		}

		\Fail::log('Line::accountNumber.empty');

	}

	/**
	 * Le compte retiré d'une ligne, par un geste qui le demande explicitement : il ne passe pas par
	 * update(), dont checkAccountNumber() refuse un NULL pour la raison ci-dessus, et une absence de
	 * compte n'a rien à apprendre. La nature retenue part avec lui : elle dit pour quelle nature le compte
	 * a été choisi. Un bien qui perd son compte rend à ses lignes de frais leur proposition de charge
	 * (`LineShareLib::synchronizeAccount()`), dans la même transaction.
	 */
	public static function removeAccountNumber(Line $e): void {

		self::removeAccountNumberCollection(new \Collection([$e['id'] => $e]));

	}

	/**
	 * Les comptes de plusieurs lignes retirés d'un seul geste (`\preaccounting\PurchaseLib::leaveSet()`), dans une
	 * transaction et par un seul recalcul de l'historique : il tient pour écrites toutes les lignes du geste, et
	 * aucune ne reçoit de l'historique le compte qu'une autre ligne du même geste vient de perdre, quel que soit
	 * l'ordre du retrait.
	 */
	public static function removeAccountNumberCollection(\Collection $cLine): void {

		Line::model()->beginTransaction();

		try {

			LineShareLib::synchronizeAccount($cLine, NULL);

			foreach($cLine as $e) {

				$e['accountNumber'] = NULL;
				$e['accountNumberHistory'] = NULL;
				$e['dictionaryNature'] = NULL;

				parent::update($e, ['accountNumber', 'accountNumberHistory', 'dictionaryNature']);

			}

			self::updateCouplesByHistory($cLine);

		} catch(\Throwable $exception) {

			Line::model()->rollBack();

			throw $exception;

		}

		Line::model()->commit();

	}

	/**
	 * Retire des lignes reçues les numéros de compte que `$classesKept` ne contient pas, à la
	 * réinitialisation de la comptabilité (`ResetLib::reset()`) : le plan qui les portait est effacé.
	 *
	 * Écriture de masse en tableau, une par colonne : le critère se juge colonne par colonne, et une ligne
	 * au compte du plan dont seule la proposition est personnalisée garde son compte. Une proposition
	 * retirée emporte sa source, qui ne dit plus rien sans elle. Rien n'est appris : le geste efface un
	 * plan, il ne corrige pas une ligne. Les parts dont l'une des deux lignes perd son compte partent avant
	 * lui, tant qu'on voit encore lequel elle perd.
	 */
	public static function removeAccountNumbers(array $classesKept): void {

		LineShareLib::deleteByReset($classesKept);

		Line::model()
			->whereAccountNumber('NOT IN', $classesKept)
			->update([
				'accountNumber' => NULL,
				'accountNumberHistory' => NULL,
			]);

		Line::model()
			->whereProposedAccountNumber('NOT IN', $classesKept)
			->update([
				'proposedAccountNumber' => NULL,
				'proposedAccountOrigin' => NULL,
			]);

	}

	/**
	 * L'écriture et l'apprentissage de la nature sont un seul geste, donc une seule transaction : sans
	 * elle, un échec de l'apprentissage laisserait la ligne écrite et la nature non apprise.
	 *
	 * ⚠️ Elle couvre deux bases, et ne le peut que parce que `StructureLib::connectDatabase()` les pose
	 * sur la même connexion et que `Module::beginTransaction()` empile par serveur et non par base
	 * (`Module.php:1853`). Le jour où une base de structure part sur un autre serveur, la transaction
	 * se scinde sans erreur.
	 */
	public static function update(Line $e, array $properties): void {

		$fw = new \FailWatch();

		self::checkAccountNumber($e, $properties);

		$fw->validate();

		$properties = self::dropHistory($e, $properties);

		Line::model()->beginTransaction();

			self::synchronizeShares(new \Collection([$e['id'] => $e]), $e, $properties);
			parent::update($e, $properties);
			self::learnNature(new \Collection([$e['id'] => $e]), $e, $properties);

			if(in_array('accountNumber', $properties)) {
				self::updateCouplesByHistory(new \Collection([$e['id'] => $e]));
			}

		self::close($fw);

	}

	/**
	 * Redéfinie et non héritée : `LineCrud::updateCollection()` écrit le lot d'un seul UPDATE mais
	 * n'apprend rien. Même motif que `map\BedLib::updateCollection()`, seul autre cas du dépôt.
	 */
	public static function updateCollection(\Collection $c, Line $e, array $properties): void {

		$fw = new \FailWatch();

		self::checkAccountNumber($e, $properties);

		$fw->validate();

		$properties = self::dropHistory($e, $properties);

		Line::model()->beginTransaction();

			self::synchronizeShares($c, $e, $properties);
			parent::updateCollection($c, $e, $properties);
			self::learnNature($c, $e, $properties);

			if(in_array('accountNumber', $properties)) {
				self::updateCouplesByHistory($c);
			}

		self::close($fw);

		// Une nature écrite seule ne pose aucun compte, et la trace porte sur le compte
		if(in_array('accountNumber', $properties)) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_INVOICING_ACCOUNT, [
				'nLine' => $c->count(),
				'accountNumber' => $e['accountNumber'],
			]);
		}

	}

	/**
	 * Un compte écrit par la structure, même identique à celui que l'historique avait posé, n'en vient plus :
	 * l'écrire vaut confirmation (arbitrage du 2026-12-10), et la baguette tombe avec la marque.
	 */
	private static function dropHistory(Line $e, array $properties): array {

		if(in_array('accountNumber', $properties) === FALSE) {
			return $properties;
		}

		$e['accountNumberHistory'] = NULL;

		return array_values(array_unique([...$properties, 'accountNumberHistory']));

	}

	/** Avant l'écriture du compte, qui ne se relirait plus : les parts qu'il défait partent (I4e). */
	private static function synchronizeShares(\Collection $cLine, Line $e, array $properties): void {

		if(in_array('accountNumber', $properties)) {
			LineShareLib::synchronizeAccount($cLine, $e['accountNumber']);
		}

	}

	private static function close(\FailWatch $fw): void {

		if($fw->ko()) {
			Line::model()->rollBack();
		} else {
			Line::model()->commit();
		}

		$fw->validate();

	}

}
?>
