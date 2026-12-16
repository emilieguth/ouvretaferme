<?php
namespace fees;

/**
 * Le relevé des honoraires d'une année civile, calculé à chaque lecture : ce qui a été payé à chaque bénéficiaire sur
 * les comptes de `FeesSetting::ACCOUNTS`, par nature proposée, et ce qui reste à contrôler.
 *
 * L'assiette est faite des sommes payées dans l'année civile, TTC, à la date du paiement
 * (BOI-BIC-DECLA-30-70-20-20250212 § 160 et 400) : la date de l'écriture en trésorerie et au livre des recettes, la
 * date du règlement en comptabilité d'engagement (`PaymentLib`). L'exercice n'entre pas en compte, seule l'année
 * civile compte.
 */
class BeneficiaryLib extends BeneficiaryCrud {

	/** Ce que le relevé lit d'un bénéficiaire, celui de l'écriture comme celui d'une affectation. */
	private const THIRD_PARTY_SELECTION = ['name', 'legalName', 'type', 'lastName', 'firstNames', 'siret', 'siren', 'profession', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'legalCityCode', 'country'];

	/**
	 * @return array [
	 *   'year' => int,
	 *   'beneficiaries' => [id du tiers => ['eThirdParty', 'groups' => [groupe => montant], 'total', 'isRetained', 'operations' => [...], 'missing' => [...], 'isProfessionMissing', 'isNatureMissing']],
	 *     une écriture de 'operations' étant ['eOperation', 'group', 'amount', 'fromOpening', 'assigned'], 'fromOpening' vrai
	 *     quand un à-nouveau en règle une part, 'assigned' quand l'écriture est sans tiers et que la structure la compte
	 *     pour ce bénéficiaire (`fees\Assignment`) ;
	 *   'withoutThirdParty' => ['operations' => [...], 'total'], les écritures sans tiers que rien n'affecte ;
	 *   'assigned' => [...], les écritures sans tiers comptées pour un bénéficiaire, chacune avec son 'eThirdParty' ;
	 *   'unpaid' => [...], factures de l'année non réglées au 31 décembre, hors du total (§ 160), sans la part qu'un avoir
	 *     resté ouvert éteint quand l'exercice suivant recoupe l'année (`allocate()`) ;
	 *   'paymentProvider' => [...], commissions d'un prestataire de paiement, hors du total, au choix de la structure ;
	 *   'deeds' => [...], frais d'actes et de contentieux, hors du total, au choix de la structure (`FeesSetting::DEEDS_ACCOUNTS`) ;
	 *   'openingWithoutPrevious' => [...], règlements de l'année sur une dette d'un exercice tenu hors de Ouvretaferme ;
	 *   'openingUnallocated' => [...], part d'un règlement d'à-nouveau versée au-delà des factures que l'exercice d'avant
	 *     permet de retrouver ;
	 *   'creditNoteOtherNature' => [...], part d'un avoir resté ouvert dans un à-nouveau, qui ne désigne pas sa facture,
	 *     déduite d'une dette d'une autre nature que la sienne (`allocate()`), pour les tiers réglés dans l'année ;
	 *   'openFromAccrual' => [...], charges restées dues à la clôture d'un exercice à l'engagement suivi d'un exercice de
	 *     trésorerie, dont aucune écriture ne date le règlement,
	 * ]
	 */
	public static function getByYear(int $year): array {

		$from = $year.'-01-01';
		$to = $year.'-12-31';

		$cFinancialYear = \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection())
			->whereStartDate('<=', $to)
			->whereEndDate('>=', $from)
			->sort(['startDate' => SORT_ASC])
			->getCollection();

		$lines = [];
		$unpaid = [];
		$openingWithoutPrevious = [];
		$openingUnallocated = [];
		$creditNoteOtherNature = [];
		$openFromAccrual = [];

		foreach($cFinancialYear as $eFinancialYear) {

			if($eFinancialYear->isAccrualEnabled()) {
				self::readAccrual($eFinancialYear, $from, $to, $lines, $unpaid, $openingWithoutPrevious, $openingUnallocated, $creditNoteOtherNature);
			} else {

				foreach(self::getCharges($eFinancialYear, $from, $to) as $line) {
					$lines[] = $line + ['paid' => $line['amount'], 'fromOpening' => FALSE];
				}

				// Le premier exercice de trésorerie après un exercice à l'engagement, dans l'année où il commence
				if($eFinancialYear['startDate'] >= $from) {
					$openFromAccrual = array_merge($openFromAccrual, self::getOpenFromAccrual($eFinancialYear));
				}

			}

		}

		$report = [
			'year' => $year,
			'beneficiaries' => [],
			'withoutThirdParty' => ['operations' => [], 'total' => 0.0],
			'assigned' => [],
			'unpaid' => $unpaid,
			'paymentProvider' => ['operations' => [], 'total' => 0.0],
			'deeds' => ['operations' => [], 'total' => 0.0],
			'openingWithoutPrevious' => $openingWithoutPrevious,
			'openingUnallocated' => $openingUnallocated,
			'creditNoteOtherNature' => $creditNoteOtherNature,
			'openFromAccrual' => $openFromAccrual,
		];

		$deedsPrefixes = array_map(strval(...), array_keys(FeesSetting::DEEDS_ACCOUNTS));

		$eDeclaration = DeclarationLib::getByYear($year);
		$assigned = self::getAssigned($eDeclaration);

		foreach($lines as $line) {

			$paid = round($line['paid'], 2);

			if($paid === 0.0) {
				continue;
			}

			$eOperation = $line['eOperation'];
			$eThirdParty = $eOperation['thirdParty'];
			// Une ligne réglée, en tout ou en partie, par un à-nouveau de l'exercice suivant ou de l'exercice lui-même : sa part
			// suit la répartition de `getOpeningRatio()`, que l'écran explique à la structure
			$detail = ['eOperation' => $eOperation, 'group' => $line['group'], 'amount' => $paid, 'fromOpening' => $line['fromOpening'], 'assigned' => FALSE];

			// Les frais d'actes, avec ou sans tiers : la structure dit s'ils rémunèrent un avocat ou un expert
			if(array_any($deedsPrefixes, fn(string $prefix) => str_starts_with($eOperation['accountLabel'], $prefix))) {
				$report['deeds']['operations'][] = $detail;
				$report['deeds']['total'] += $paid;
				continue;
			}

			if($eThirdParty->empty()) {

				// L'écriture qui ne se modifie plus et que la structure compte pour un bénéficiaire. Elle ne l'est que tant
				// qu'elle n'a pas de tiers : rattachée depuis, c'est son tiers qui compte
				if(isset($assigned[$eOperation['id']]) === FALSE) {
					$report['withoutThirdParty']['operations'][] = $detail;
					$report['withoutThirdParty']['total'] += $paid;
					continue;
				}

				$eThirdParty = $assigned[$eOperation['id']];
				$detail['assigned'] = TRUE;
				$report['assigned'][] = $detail + ['eThirdParty' => $eThirdParty];

			}

			// Les commissions qu'un prestataire de paiement retient sur un encaissement, que le cahier de caisse passe au
			// 6222 sous son nom (`\cash\CashSetting::getThirdPartyName()`) : le prestataire ne procure pas la vente
			// (§ 180), et aucun texte lu ne dit si elles relèvent des courtages de banque que le § 290 écarte.
			// Elles ne se proposent pas d'office et ne s'écartent pas non plus
			if(self::isPaymentProvider($eOperation)) {
				$report['paymentProvider']['operations'][] = $detail;
				$report['paymentProvider']['total'] += $paid;
				continue;
			}

			$report['beneficiaries'][$eThirdParty['id']] ??= [
				'eThirdParty' => $eThirdParty,
				'groups' => [],
				'total' => 0.0,
				'operations' => [],
			];

			$beneficiary = &$report['beneficiaries'][$eThirdParty['id']];
			$beneficiary['groups'][$line['group']] = round(($beneficiary['groups'][$line['group']] ?? 0.0) + $paid, 2);
			$beneficiary['total'] = round($beneficiary['total'] + $paid, 2);
			$beneficiary['operations'][] = $detail;
			unset($beneficiary);

		}

		$report['withoutThirdParty']['total'] = round($report['withoutThirdParty']['total'], 2);
		$report['paymentProvider']['total'] = round($report['paymentProvider']['total'], 2);
		$report['deeds']['total'] = round($report['deeds']['total'], 2);

		$choices = DeclarationLib::getChoices($eDeclaration);

		foreach($report['beneficiaries'] as $thirdParty => $beneficiary) {

			$cAmount = $choices[$thirdParty]['cAmount'] ?? new \Collection();

			// Toutes natures additionnées, et au-delà du seuil seulement (§ 140)
			$beneficiary['isRetained'] = ($beneficiary['total'] > FeesSetting::THRESHOLD);
			$beneficiary['missing'] = self::getMissing($beneficiary['eThirdParty']);
			$beneficiary['isProfessionMissing'] = ($beneficiary['eThirdParty']['profession'] === NULL);
			$beneficiary['isNatureMissing'] = (
				$beneficiary['isRetained'] and
				array_key_exists(Amount::UNPROPOSED, $beneficiary['groups']) and
				$cAmount->offsetExists(Amount::UNPROPOSED) === FALSE
			);
			$beneficiary['dsn'] = ($choices[$thirdParty]['eBeneficiary']['dsn'] ?? FALSE);
			$beneficiary['cAmount'] = $cAmount;
			$beneficiary['declared'] = DeclarationLib::getDeclared($beneficiary['groups'], $cAmount);
			$beneficiary['declaredTotal'] = round(array_sum(array_column($beneficiary['declared'], 'amount')), 2);

			$report['beneficiaries'][$thirdParty] = $beneficiary;

		}

		uasort($report['beneficiaries'], fn(array $a, array $b) => $b['total'] <=> $a['total']);

		$report['checkCount'] = self::getCheckCount($report);

		return $report;

	}

	/**
	 * L'année la plus récente du relevé où le tiers a une écriture d'honoraires ou de frais d'actes, ou une écriture sans
	 * tiers comptée pour lui, NULL s'il n'en a aucune. L'année est celle de l'écriture : à l'engagement, son règlement
	 * peut tomber l'année suivante, que le sélecteur d'année du relevé atteint. Les comptes se lisent exercice par
	 * exercice, le 6225 n'étant un honoraire qu'au plan agricole.
	 */
	public static function getLastYearByThirdParty(\thirdParty\ThirdParty $eThirdParty): ?int {

		$years = DeclarationLib::getYears();
		$from = $years[0].'-01-01';
		$to = end($years).'-12-31';

		$cFinancialYear = \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection())
			->whereStartDate('<=', $to)
			->whereEndDate('>=', $from)
			->sort(['startDate' => SORT_DESC])
			->getCollection();

		$last = NULL;

		foreach($cFinancialYear as $eFinancialYear) {

			$date = \journal\Operation::model()
				->whereFinancialYear($eFinancialYear)
				->whereThirdParty($eThirdParty)
				->whereIsOpening(FALSE)
				->or(...array_map(
					fn(string $prefix) => fn() => $this->whereAccountLabel('LIKE', $prefix.'%'),
					FeesSetting::getPrefixesWithDeeds($eFinancialYear)
				))
				->whereDate('>=', $from)
				->whereDate('<=', $to)
				->getValue(new \Sql('MAX(date)', 'string'));

			if($date !== NULL) {
				$last = (int)substr($date, 0, 4);
				break;
			}

		}

		$assigned = Declaration::model()
			->whereId('IN', Assignment::model()
				->select('declaration')
				->whereThirdParty($eThirdParty)
				->getSql())
			->getValue(new \Sql('MAX(year)', 'int'));

		if($assigned === NULL) {
			return $last;
		}

		return max($last ?? $assigned, $assigned);

	}

	/**
	 * Les tiers des affectations de la déclaration, par écriture. Une affectation dont le tiers a été supprimé ne compte
	 * plus : son écriture revient parmi les écritures sans tiers.
	 *
	 * @return array [id de l'écriture => \thirdParty\ThirdParty]
	 */
	private static function getAssigned(Declaration $eDeclaration): array {

		$assignments = DeclarationLib::getAssignments($eDeclaration);

		if($assignments === []) {
			return [];
		}

		$cThirdParty = \thirdParty\ThirdParty::model()
			->select(['id', ...self::THIRD_PARTY_SELECTION])
			->whereId('IN', array_values(array_unique($assignments)))
			->getCollection(NULL, NULL, 'id');

		$assigned = [];

		foreach($assignments as $operation => $thirdParty) {

			if($cThirdParty->offsetExists($thirdParty)) {
				$assigned[$operation] = $cThirdParty[$thirdParty];
			}

		}

		return $assigned;

	}

	/**
	 * La ligne est-elle une commission qu'un prestataire de paiement retient sur un encaissement ? Le cahier de caisse la
	 * passe au 6222 sous le nom du prestataire (`\cash\CashSetting::getThirdPartyName()`).
	 */
	public static function isPaymentProvider(\journal\Operation $eOperation): bool {

		return (
			$eOperation['thirdParty']->notEmpty() and
			str_starts_with($eOperation['accountLabel'], (string)\account\AccountSetting::CHARGE_COMMISSION_ACCOUNT_CLASS) and
			in_array($eOperation['thirdParty']['name'], array_map(\cash\CashSetting::getThirdPartyName(...), [\cash\Transaction::STRIPE, \cash\Transaction::SUMUP]), TRUE)
		);

	}

	/** Les bénéficiaires au-delà du seuil. */
	public static function getRetained(array $report): array {
		return array_filter($report['beneficiaries'], fn(array $beneficiary) => $beneficiary['isRetained']);
	}

	/**
	 * Ce qui manque à la fiche du tiers pour que la déclaration ne soit pas rejetée : la nature, le nom et les prénoms
	 * d'une personne physique (rejets 310 et 311), l'adresse, son code postal, sa commune et son code INSEE en France
	 * (rejets 312 à 314). La profession (alerte 413) se signale à part, sans bloquer.
	 */
	public static function getMissing(\thirdParty\ThirdParty $eThirdParty): array {

		$missing = [];

		if($eThirdParty['type'] === NULL) {
			$missing[] = 'type';
		} else if($eThirdParty['type'] === \thirdParty\ThirdParty::NATURAL) {

			foreach(['lastName', 'firstNames'] as $property) {
				if($eThirdParty[$property] === NULL) {
					$missing[] = $property;
				}
			}

		}

		foreach(['legalStreet1', 'legalPostcode', 'legalCity'] as $property) {
			if($eThirdParty[$property] === NULL) {
				$missing[] = $property;
			}
		}

		$isFrance = ($eThirdParty['country']->empty() or $eThirdParty['country']['id'] === \user\UserSetting::FR);

		if($isFrance and $eThirdParty['legalCityCode'] === NULL) {
			$missing[] = 'legalCityCode';
		}

		return $missing;

	}

	/**
	 * Les charges d'un exercice à l'engagement, comptées à leur règlement dans l'année (`PaymentLib`), et les factures
	 * de l'année non réglées au 31 décembre, montrées à part : le crédit d'un compte fournisseur non encore payé vaut-il
	 * mise à disposition (§ 160) ? Les textes lus ne le tranchent pas, la structure les ajoute ou non.
	 *
	 * Les dettes reprises en à-nouveaux se rapportent aux factures de l'exercice d'avant restées ouvertes à sa clôture,
	 * la plus ancienne d'abord (`getOpeningRatio()`), quand Ouvretaferme le tient. Sinon le règlement ne se rattache à
	 * aucune charge et va au Contrôle, comme la part qu'il verse au-delà des factures retrouvées.
	 */
	private static function readAccrual(\financialYear\FinancialYear $eFinancialYear, string $from, string $to, array &$lines, array &$unpaid, array &$openingWithoutPrevious, array &$openingUnallocated, array &$creditNoteOtherNature): void {

		$charges = self::getCharges($eFinancialYear, NULL, NULL);

		$pieces = self::getPieces($charges);

		$paidInYear = PaymentLib::getPaidByHash($eFinancialYear, $pieces, $from, $to);
		$paidAtEnd = PaymentLib::getPaidByHash($eFinancialYear, $pieces, NULL, min($to, $eFinancialYear['endDate']));

		// Ce que l'exercice suivant règle de ce qui est resté ouvert à la clôture de celui-ci, s'il recoupe l'année
		$eFinancialYearNext = \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection())
			->whereStartDate(date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 day')))
			->get();

		$opening = ['ratio' => [], 'deducted' => [], 'unallocated' => [], 'otherNature' => []];

		if(
			$eFinancialYearNext->notEmpty() and
			$eFinancialYearNext->isAccrualEnabled() and
			$eFinancialYearNext['startDate'] <= $to
		) {
			$opening = self::getOpeningRatio($eFinancialYearNext, $eFinancialYear, self::getThirdParties($charges), self::getNatures($charges), $from, $to);
		}

		self::addUnallocated($opening['unallocated'], $openingUnallocated);
		self::addUnallocated($opening['otherNature'], $creditNoteOtherNature);

		foreach($charges as $line) {

			$hash = self::getPiece($line['eOperation']);
			$thirdParty = $line['eOperation']['thirdParty']->empty() ? NULL : $line['eOperation']['thirdParty']['id'];

			$open = 1.0 - $paidAtEnd[$hash];
			$isOpeningRead = ($thirdParty !== NULL and $eFinancialYear['endDate'] < $to);
			$fromOpening = $isOpeningRead ? ($opening['ratio'][$hash] ?? 0.0) : 0.0;
			$deducted = $isOpeningRead ? ($opening['deducted'][$hash] ?? 0.0) : 0.0;

			$lines[] = $line + ['paid' => $line['amount'] * ($paidInYear[$hash] + $fromOpening), 'fromOpening' => ($fromOpening !== 0.0)];

			// Une facture de l'année que rien ne règle au 31 décembre, hors de ce qu'un avoir en éteint, et un avoir
			// hors de ce qu'il éteint
			$unpaidRatio = $open - $fromOpening - $deducted;

			if(
				$line['eOperation']['date'] >= $from and
				$line['eOperation']['date'] <= $to and
				round($line['amount'] * $unpaidRatio, 2) !== 0.0
			) {
				$unpaid[] = ['eOperation' => $line['eOperation'], 'group' => $line['group'], 'amount' => round($line['amount'] * $unpaidRatio, 2)];
			}

		}

		// Les à-nouveaux de cet exercice, quand le précédent ne recoupe pas l'année : il n'a pas été lu
		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		if($eFinancialYearPrevious->notEmpty() and $eFinancialYearPrevious['endDate'] >= $from) {
			return;
		}

		if($eFinancialYearPrevious->notEmpty() and $eFinancialYearPrevious->isAccrualEnabled()) {

			$chargesPrevious = self::getCharges($eFinancialYearPrevious, NULL, NULL);

			$opening = self::getOpeningRatio($eFinancialYear, $eFinancialYearPrevious, self::getThirdParties($chargesPrevious), self::getNatures($chargesPrevious), $from, $to);

			foreach($chargesPrevious as $line) {

				$hash = self::getPiece($line['eOperation']);

				if($line['eOperation']['thirdParty']->notEmpty() and array_key_exists($hash, $opening['ratio'])) {
					$lines[] = $line + ['paid' => $line['amount'] * $opening['ratio'][$hash], 'fromOpening' => TRUE];
				}

			}

			self::addUnallocated($opening['unallocated'], $openingUnallocated);
			self::addUnallocated($opening['otherNature'], $creditNoteOtherNature);

			return;

		}

		// Sans exercice d'avant tenu à l'engagement dans Ouvretaferme, un règlement d'à-nouveau ne se rattache à aucune
		// charge : il se montre pour les tiers qui ont des honoraires dans cet exercice, la structure l'ajoute ou non
		foreach(PaymentLib::getPaidFromOpening($eFinancialYear, self::getThirdParties($charges), $from, $to) as $thirdParty => $amount) {

			if(round($amount, 2) !== 0.0) {
				$openingWithoutPrevious[] = ['thirdParty' => $thirdParty, 'amount' => round($amount, 2)];
			}

		}

	}

	/** Un montant par tiers que le Contrôle montre, à la forme de `openingWithoutPrevious`. */
	private static function addUnallocated(array $unallocated, array &$openingUnallocated): void {

		foreach($unallocated as $thirdParty => $amount) {
			$openingUnallocated[] = ['thirdParty' => $thirdParty, 'amount' => $amount];
		}

	}

	/**
	 * La pièce d'une ligne : son `hash`, ou la ligne elle-même pour une écriture qui n'en porte pas, payée à sa date.
	 */
	private static function getPiece(\journal\Operation $eOperation): string {
		return $eOperation['hash'] ?? 'operation-'.$eOperation['id'];
	}

	/**
	 * Les pièces des charges, avec leur date et la date de règlement que porte l'une de leurs lignes de charge.
	 *
	 * @return array [pièce => ['date', 'paymentDate']]
	 */
	private static function getPieces(array $charges): array {

		$pieces = [];

		foreach($charges as $line) {

			$piece = self::getPiece($line['eOperation']);

			$pieces[$piece] ??= ['date' => $line['eOperation']['date'], 'paymentDate' => NULL];
			$pieces[$piece]['paymentDate'] ??= $line['eOperation']['paymentDate'];

		}

		return $pieces;

	}

	/** Les tiers des charges, sans doublon. */
	private static function getThirdParties(array $charges): array {
		return array_values(array_unique(array_filter(array_map(fn(array $line) => $line['eOperation']['thirdParty']->empty() ? NULL : $line['eOperation']['thirdParty']['id'], $charges))));
	}

	/**
	 * La nature de chaque pièce des charges : ses groupes, triés et joints. Une pièce absente du tableau ne porte aucune
	 * charge du relevé (un achat au 6061), et sa nature est la chaîne vide.
	 *
	 * @return array [pièce => nature]
	 */
	private static function getNatures(array $charges): array {

		$groups = [];

		foreach($charges as $line) {
			$groups[self::getPiece($line['eOperation'])][$line['group']] = TRUE;
		}

		return array_map(function(array $pieceGroups): string {
			$pieceGroups = array_keys($pieceGroups);
			sort($pieceGroups);
			return implode(',', $pieceGroups);
		}, $groups);

	}

	/**
	 * Les charges d'un exercice à l'engagement restées dues à sa clôture, quand l'exercice qui le suit est tenu en
	 * trésorerie : ce dernier ne lettre pas, et rien ne dit quand ni comment le reste dû a été réglé. Elles se montrent
	 * au Contrôle, la structure les ajoute ou non à l'année de leur règlement.
	 *
	 * @return array [['eOperation', 'group', 'amount']]
	 */
	private static function getOpenFromAccrual(\financialYear\FinancialYear $eFinancialYear): array {

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		if($eFinancialYearPrevious->empty() or $eFinancialYearPrevious->isAccrualEnabled() === FALSE) {
			return [];
		}

		$charges = self::getCharges($eFinancialYearPrevious, NULL, NULL);
		$paidAtEnd = PaymentLib::getPaidByHash($eFinancialYearPrevious, self::getPieces($charges), NULL, $eFinancialYearPrevious['endDate']);

		$open = [];

		foreach($charges as $line) {

			$amount = round($line['amount'] * (1.0 - $paidAtEnd[self::getPiece($line['eOperation'])]), 2);

			if($amount !== 0.0) {
				$open[] = ['eOperation' => $line['eOperation'], 'group' => $line['group'], 'amount' => $amount];
			}

		}

		return $open;

	}

	/**
	 * La part de chaque pièce de l'exercice d'avant, restée due à sa clôture, que les règlements d'à-nouveaux de
	 * `$eFinancialYear` paient entre deux dates, par pièce, et ce que ces règlements versent au-delà des pièces
	 * retrouvées, par tiers.
	 *
	 * Un règlement lettré sur un à-nouveau global ne dit plus quelle facture il paie. Sans indication de la structure,
	 * il s'impute d'abord sur la dette la plus ancienne, puis au prorata entre les dettes du même jour, et jamais
	 * au-delà de ce qui en restait dû (Code civil, art. 1342-10, version en vigueur depuis le 01/10/2016, appliqué à
	 * l'assiette de la déclaration par déduction : aucun texte fiscal lu ne répartit un versement partiel). Ouvretaferme
	 * ne tient ni échéance ni intérêt à payer : l'ancienneté se lit à la date de la pièce, ce qui est une déduction. Le
	 * montant qui en sort est un défaut, que la structure corrige.
	 *
	 * Toutes les factures du tiers entrent dans l'imputation, honoraires ou non : la nature de la charge ne donne
	 * aucune priorité au règlement. Un avoir resté ouvert se déduit des dettes avant l'imputation du règlement, et ne
	 * reçoit rien de lui (`allocate()`). La part d'un avoir déduite d'une dette d'une autre nature va au Contrôle, l'année
	 * où le tiers reçoit un règlement d'à-nouveau.
	 *
	 * Un à-nouveau peut dépasser les pièces que l'exercice d'avant permet de retrouver : saisi à la main, facture sans
	 * pièce, lettrage refait. Ce que le règlement verse au-delà ne se rattache à aucune charge et peut payer des
	 * honoraires : il va au Contrôle, la structure l'ajoute ou non.
	 *
	 * @param array $thirdParties les tiers dont les charges sont lues
	 * @param array $natures la nature des pièces de l'exercice d'avant (`getNatures()`)
	 * @return array [
	 *   'ratio' => [pièce de l'exercice d'avant => part de la pièce réglée entre `$from` et `$to`],
	 *   'deducted' => [pièce de l'exercice d'avant => part de la pièce que les avoirs éteignent, et part d'un avoir éteinte],
	 *   'unallocated' => [id du tiers => montant réglé entre `$from` et `$to` qu'aucune pièce ne reçoit],
	 *   'otherNature' => [id du tiers réglé entre `$from` et `$to` => part de ses avoirs déduite d'une dette d'une autre nature],
	 * ]
	 */
	private static function getOpeningRatio(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearPrevious, array $thirdParties, array $natures, string $from, string $to): array {

		if($thirdParties === []) {
			return ['ratio' => [], 'deducted' => [], 'unallocated' => [], 'otherNature' => []];
		}

		$cOperationSupplier = \journal\Operation::model()
			->select(['hash', 'date', 'accountLabel', 'thirdParty', 'type', 'amount', 'lettering'])
			->whereFinancialYear($eFinancialYearPrevious)
			->whereAccountLabel('LIKE', PaymentLib::SUPPLIER_CLASS.'%')
			->whereIsOpening(FALSE)
			->whereThirdParty('IN', $thirdParties)
			->whereHash('!=', NULL)
			->getCollection();

		$invoices = [];

		foreach($cOperationSupplier as $eOperation) {

			$invoices[$eOperation['hash']] ??= ['thirdParty' => $eOperation['thirdParty']['id'], 'date' => $eOperation['date'], 'amount' => 0.0, 'letteringGroup' => NULL];
			$invoices[$eOperation['hash']]['amount'] -= $eOperation->getSignedAmount();

			// Le groupe de lettrage, comme `PaymentLib` le lit : un même code sur deux sous-comptes 401 fait deux groupes
			if($eOperation['lettering'] !== NULL) {
				$invoices[$eOperation['hash']]['letteringGroup'] ??= \journal\LetteringLib::getGroupKey($eFinancialYearPrevious['id'], $eOperation['lettering'], $eOperation['accountLabel'], $eOperation['thirdParty']['id']);
			}

		}

		// Les factures et les avoirs, une pièce soldée dans l'exercice ne portant plus rien
		$invoices = array_filter($invoices, fn(array $invoice) => round($invoice['amount'], 2) !== 0.0);

		$paidAtEnd = PaymentLib::getPaidByHash(
			$eFinancialYearPrevious,
			array_map(fn(array $invoice) => ['date' => $invoice['date'], 'paymentDate' => NULL], $invoices),
			NULL,
			$eFinancialYearPrevious['endDate']
		);

		$debts = array_fill_keys($thirdParties, []);

		foreach($invoices as $hash => $invoice) {

			$open = $invoice['amount'] * (1.0 - $paidAtEnd[$hash]);

			if(round($open, 2) !== 0.0) {
				$debts[$invoice['thirdParty']][$hash] = ['date' => $invoice['date'], 'open' => $open, 'nature' => $natures[$hash] ?? '', 'letteringGroup' => $invoice['letteringGroup']];
			}

		}

		$paidBefore = PaymentLib::getPaidFromOpening($eFinancialYear, $thirdParties, NULL, date('Y-m-d', strtotime($from.' - 1 day')));
		$paidUntil = PaymentLib::getPaidFromOpening($eFinancialYear, $thirdParties, NULL, $to);

		$ratio = [];
		$unallocated = [];
		$otherNature = [];

		foreach($paidUntil as $thirdParty => $amount) {

			$allocatedUntil = self::allocate($debts[$thirdParty], $amount);
			$allocatedBefore = self::allocate($debts[$thirdParty], $paidBefore[$thirdParty] ?? 0.0);

			foreach($allocatedUntil['allocated'] as $hash => $allocated) {
				$ratio[$hash] = ($allocated - $allocatedBefore['allocated'][$hash]) / $invoices[$hash]['amount'];
			}

			$left = round($allocatedUntil['left'] - $allocatedBefore['left'], 2);

			if($left !== 0.0) {
				$unallocated[$thirdParty] = $left;
			}

			// La déduction des avoirs ne dépend pas du montant réglé : elle se montre les années où le tiers est réglé
			if(
				round($amount - ($paidBefore[$thirdParty] ?? 0.0), 2) !== 0.0 and
				round($allocatedUntil['otherNature'], 2) !== 0.0
			) {
				$otherNature[$thirdParty] = round($allocatedUntil['otherNature'], 2);
			}

		}

		// La déduction des avoirs ne dépend pas d'un règlement : elle vaut pour tous les tiers, réglés ou non
		$deducted = [];

		foreach($debts as $debtsThirdParty) {
			foreach(self::allocate($debtsThirdParty, 0.0)['deducted'] as $hash => $amount) {
				if(round($amount, 2) !== 0.0) {
					$deducted[$hash] = $amount / $invoices[$hash]['amount'];
				}
			}
		}

		return ['ratio' => $ratio, 'deducted' => $deducted, 'unallocated' => $unallocated, 'otherNature' => $otherNature];

	}

	/**
	 * Un montant imputé sur des dettes, la plus ancienne d'abord, au prorata entre celles du même jour, sans dépasser
	 * ce qui en reste dû (`getOpeningRatio()`).
	 *
	 * Les avoirs restés ouverts se déduisent des dettes avant l'imputation, le plus ancien d'abord, et ne reçoivent
	 * rien du règlement : aucune nature ne reçoit donc un montant négatif. Un avoir se déduit de la facture qu'il
	 * désigne (CGI, art. 289, I, 5, version du 31/12/2023), puis des autres dettes du tiers dans l'ordre d'imputation
	 * des paiements, que le Code civil transpose à la compensation de plusieurs dettes (art. 1347 et 1347-4, en vigueur
	 * depuis le 01/10/2016 ; art. 1342-10). Qu'un avoir de fournisseur soit une compensation au sens de l'art. 1347 est
	 * une qualification, pas une phrase écrite. Ouvretaferme n'a aucun champ par lequel l'écriture d'un avoir désigne
	 * une facture : la désignation se lit au lettrage, l'avoir lettré avec la facture qu'il corrige dans le même groupe
	 * que `PaymentLib` (même code, même compte fournisseur, même tiers). Que le lettrage vaille désignation est une
	 * lecture déduite, aucun texte ne le dit. Entre dettes du même jour, l'avoir va d'abord à celles de sa nature, qui ne
	 * sont pas « toutes choses égales » avec les autres, puis au prorata.
	 *
	 * Un avoir qui ne désigne pas sa facture et se déduit d'une dette d'une autre nature (un avoir d'honoraires sur un
	 * achat plus ancien) n'est tranché par aucun texte lu : selon la lecture, le total déclaré change. Sa part est rendue
	 * dans `otherNature`, que le Contrôle montre.
	 *
	 * @param array $debts [pièce => ['date', 'open', 'nature', 'letteringGroup']], un avoir de montant négatif,
	 *   `letteringGroup` étant la clé de `\journal\LetteringLib::getGroupKey()`
	 * @return array [
	 *   'allocated' => [pièce => montant imputé, nul pour un avoir],
	 *   'deducted' => [pièce => montant que les avoirs éteignent, négatif pour un avoir : la part de lui-même qu'il éteint],
	 *   'left' => montant qu'aucune dette ne reçoit,
	 *   'otherNature' => part des avoirs déduite, sans désignation, d'une dette d'une autre nature,
	 * ]
	 */
	private static function allocate(array $debts, float $amount): array {

		$allocated = array_fill_keys(array_keys($debts), 0.0);
		$left = max(0.0, $amount);

		$remaining = array_map(fn(array $debt) => $debt['open'], array_filter($debts, fn(array $debt) => $debt['open'] > 0.0));

		$creditNotes = array_filter($debts, fn(array $debt) => $debt['open'] < 0.0);
		uasort($creditNotes, fn(array $a, array $b) => strcmp($a['date'], $b['date']));

		$deducted = array_fill_keys(array_keys($debts), 0.0);
		$otherNature = 0.0;

		foreach($creditNotes as $hashCreditNote => $creditNote) {

			$designated = ($creditNote['letteringGroup'] === NULL) ? [] : array_keys(array_filter(
				array_intersect_key($debts, $remaining),
				fn(array $debt) => $debt['letteringGroup'] === $creditNote['letteringGroup']
			));

			$credit = self::deduct($remaining, $debts, $designated, $creditNote['nature'], -$creditNote['open'], $otherNature, FALSE);
			$credit = self::deduct($remaining, $debts, array_keys($remaining), $creditNote['nature'], $credit, $otherNature, TRUE);

			$deducted[$hashCreditNote] = $creditNote['open'] + $credit;

		}

		foreach($remaining as $hash => $open) {
			$deducted[$hash] = $debts[$hash]['open'] - $open;
		}

		$byDate = [];

		foreach($remaining as $hash => $open) {
			if($open > 0.0) {
				$byDate[$debts[$hash]['date']][$hash] = $open;
			}
		}

		ksort($byDate);

		foreach($byDate as $opens) {

			$open = array_sum($opens);
			$takenDate = min($left, $open);

			foreach($opens as $hash => $openPiece) {
				$allocated[$hash] = $takenDate * $openPiece / $open;
			}

			$left -= $takenDate;

		}

		return ['allocated' => $allocated, 'deducted' => $deducted, 'left' => $left, 'otherNature' => $otherNature];

	}

	/**
	 * Déduit un avoir de certaines dettes, la plus ancienne d'abord, et dans un même jour celles de sa nature d'abord,
	 * puis au prorata (`allocate()`). Quand `$countOtherNature` est vrai, la part déduite d'une autre nature s'ajoute à
	 * `$otherNature`.
	 *
	 * @return float Ce que les dettes n'ont pas reçu de l'avoir
	 */
	private static function deduct(array &$remaining, array $debts, array $hashes, string $nature, float $credit, float &$otherNature, bool $countOtherNature): float {

		$byDate = [];

		foreach($hashes as $hash) {
			if($remaining[$hash] > 0.0) {
				$byDate[$debts[$hash]['date']][($debts[$hash]['nature'] === $nature) ? 0 : 1][$hash] = $remaining[$hash];
			}
		}

		ksort($byDate);

		foreach($byDate as $byNature) {

			ksort($byNature);

			foreach($byNature as $isOther => $opens) {

				$open = array_sum($opens);
				$taken = min($credit, $open);

				foreach($opens as $hash => $openPiece) {
					$remaining[$hash] -= $taken * $openPiece / $open;
				}

				if($isOther === 1 and $countOtherNature) {
					$otherNature += $taken;
				}

				$credit -= $taken;

			}

		}

		return $credit;

	}

	/**
	 * Les lignes du Contrôle qui attendent un geste : écritures sans bénéficiaire, factures sans date de règlement,
	 * fiches à compléter et natures à choisir des bénéficiaires retenus. Les autres groupes se lisent sans geste.
	 */
	private static function getCheckCount(array $report): int {

		$retained = array_filter($report['beneficiaries'], fn(array $beneficiary) => $beneficiary['isRetained']);

		return (
			count($report['withoutThirdParty']['operations']) +
			count($report['unpaid']) +
			count(array_filter($retained, fn(array $beneficiary) => $beneficiary['missing'] !== [])) +
			count(array_filter($retained, fn(array $beneficiary) => $beneficiary['isNatureMissing']))
		);

	}

	/**
	 * Pour chaque écriture, si elle se modifie encore (`\journal\Operation::acceptUpdate()`) : la clôture et le relevé
	 * ne proposent de rattacher à son bénéficiaire qu'une écriture qui l'accepte. Le groupe et ses opérations bancaires,
	 * que lit `isSharedBetweenCashflows()`, sont chargés en une requête pour toutes les écritures.
	 *
	 * @param list<int> $operations
	 * @return array [id de l'écriture => bool]
	 */
	public static function getUpdatable(array $operations): array {

		if($operations === []) {
			return [];
		}

		$cOperation = \journal\Operation::model()
			->select([
				'id', 'hash', 'number', 'vatDeclaration', 'isOpening',
				'financialYear' => \financialYear\FinancialYear::getSelection(),
				'cOperationHash' => new \journal\OperationModel()
					->select([
						'id',
						'cOperationCashflow' => new \journal\OperationCashflowModel()
							->select(['cashflow'])
							->delegateCollection('operation'),
					])
					->delegateCollection('hash', propertyParent: 'hash'),
			])
			->whereId('IN', $operations)
			->getCollection(NULL, NULL, 'id');

		$updatable = [];

		foreach($cOperation as $eOperation) {
			$updatable[$eOperation['id']] = $eOperation->acceptUpdate();
		}

		return $updatable;

	}

	/**
	 * Les tiers que nomment les sommes lues sans geste (règlements d'à-nouveaux, avoirs d'une autre nature) et qui ne
	 * sont pas déjà parmi les bénéficiaires du relevé.
	 */
	public static function getOtherThirdParties(array $report): \Collection {

		$thirdParties = array_diff(
			array_column(array_merge($report['openingWithoutPrevious'], $report['openingUnallocated'], $report['creditNoteOtherNature']), 'thirdParty'),
			array_keys($report['beneficiaries'])
		);

		if($thirdParties === []) {
			return new \Collection();
		}

		return \thirdParty\ThirdParty::model()
			->select(['id', 'name'])
			->whereId('IN', array_unique($thirdParties))
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Pour chaque facture sans date de règlement qui porte un tiers, l'exercice où se lettre son règlement et la clé de
	 * son compte de tiers : le relevé y mène pour dater le règlement. Un exercice sans comptes de tiers n'en a pas.
	 *
	 * @return array [id de l'écriture => ['eFinancialYear', 'key']]
	 */
	public static function getUnpaidBalances(array $unpaid): array {

		$unpaid = array_filter($unpaid, fn(array $operation) => $operation['eOperation']['thirdParty']->notEmpty());

		if($unpaid === []) {
			return [];
		}

		$cFinancialYear = \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection())
			->whereId('IN', array_unique(array_map(fn(array $operation) => $operation['eOperation']['financialYear']['id'], $unpaid)))
			->getCollection(NULL, NULL, 'id');

		$balances = [];

		foreach($unpaid as $operation) {

			$eOperation = $operation['eOperation'];
			$eFinancialYear = $cFinancialYear[$eOperation['financialYear']['id']];

			if($eFinancialYear->acceptThirdPartyBalance()) {
				$balances[$eOperation['id']] = [
					'eFinancialYear' => $eFinancialYear,
					'key' => \journal\ThirdPartyBalanceLib::getKey($eOperation, $eOperation['thirdParty']),
				];
			}

		}

		return $balances;

	}

	/**
	 * Les lignes de charge d'un exercice sur les comptes de `FeesSetting::ACCOUNTS` et `DEEDS_ACCOUNTS`, entre deux dates, à-nouveaux exclus,
	 * avec leur groupe et leur montant TTC : la charge, débit moins crédit, plus la TVA payée au bénéficiaire qui lui
	 * est liée (`FeesSetting::VAT_PAID_ACCOUNTS`).
	 *
	 * L'index [financialYear, accountLabel] porte la lecture des charges, l'index [hash] celle de leur TVA.
	 *
	 * @return array [['eOperation', 'group', 'amount']]
	 */
	public static function getCharges(\financialYear\FinancialYear $eFinancialYear, ?string $from, ?string $to): array {

		$prefixes = FeesSetting::getPrefixesWithDeeds($eFinancialYear);

		$cOperation = \journal\Operation::model()
			->select([
				'id', 'financialYear', 'hash', 'date', 'accountLabel', 'description', 'document', 'type', 'amount', 'paymentDate',
				'thirdParty' => self::THIRD_PARTY_SELECTION,
			])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->or(...array_map(
				fn(string $prefix) => fn() => $this->whereAccountLabel('LIKE', $prefix.'%'),
				$prefixes
			))
			->whereDate('>=', $from, if: $from !== NULL)
			->whereDate('<=', $to, if: $to !== NULL)
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		if($cOperation->empty()) {
			return [];
		}

		$vat = [];

		$hashes = array_values(array_filter(array_unique($cOperation->getColumn('hash'))));

		if($hashes !== []) {

			$cOperationVat = \journal\Operation::model()
				->select(['operation', 'accountLabel', 'type', 'amount'])
				->whereFinancialYear($eFinancialYear)
				->whereHash('IN', $hashes)
				->whereOperation('IN', $cOperation->getIds())
				->getCollection();

			foreach($cOperationVat as $eOperationVat) {

				if(
					str_starts_with($eOperationVat['accountLabel'], FeesSetting::VAT_SELF_ASSESSED_ACCOUNT) or
					array_any(FeesSetting::VAT_PAID_ACCOUNTS, fn(string $class) => str_starts_with($eOperationVat['accountLabel'], $class)) === FALSE
				) {
					continue;
				}

				$operation = $eOperationVat['operation']['id'];
				$vat[$operation] = ($vat[$operation] ?? 0.0) + $eOperationVat->getSignedAmount();

			}

		}

		$lines = [];

		foreach($cOperation as $eOperation) {

			$prefix = array_find($prefixes, fn(string $prefix) => str_starts_with($eOperation['accountLabel'], $prefix));

			$lines[] = [
				'eOperation' => $eOperation,
				'group' => FeesSetting::ACCOUNTS[$prefix] ?? FeesSetting::DEEDS_ACCOUNTS[$prefix] ?? Amount::UNPROPOSED,
				'amount' => round($eOperation->getSignedAmount() + ($vat[$eOperation['id']] ?? 0.0), 2),
			];

		}

		return $lines;

	}

}
?>
