<?php
namespace invoicing;

Class InvoicingLib extends InvoicingCrud {

	const SYNCHRONIZE = 'invoicing.synchronize';

	// Les propriétés qu'une facture électronique reprend de la plateforme quand elle existe déjà.
	const PROPERTIES_SYNCHRONIZED = ['partnerId', 'partner', 'status', 'direction', 'processingRule', 'number', 'type', 'profile', 'notes', 'date', 'paymentDueDate', 'periodStartDate', 'periodEndDate', 'buyer', 'buyerElectronicAddress', 'buyerReference', 'buyerCountry', 'purchaseOrderReference', 'seller', 'sellerElectronicAddress', 'sellerCountry', 'priceExcludingVat', 'priceIncludingVat', 'amountDueForPayment', 'paymentDepositAmount', 'depositsReference', 'allowances', 'charges', 'vatByRate', 'vat', 'hasVat', 'vatDueDateCode', 'vatDueDate', 'createdAt', 'raw', 'synchronizedAt'];

	public static function isSelfBilledType(?int $type): bool {
		return $type !== NULL and in_array($type, InvoicingSetting::SELF_BILLED_TYPE_CODES, TRUE);
	}

	public static function isCreditNoteType(?int $type): bool {
		return $type !== NULL and in_array($type, InvoicingSetting::CREDIT_NOTE_TYPE_CODES, TRUE);
	}

	public static function isDepositType(?int $type): bool {
		return $type !== NULL and in_array($type, InvoicingSetting::DEPOSIT_TYPE_CODES, TRUE);
	}

	/**
	 * La facturation électronique se propose à qui peut la démarrer et ne l'a pas encore fait.
	 */
	public static function isPromoted(\structure\Structure $eStructure): bool {

		return (
			\company\CompanySetting::isInvoicingActive($eStructure) and
			$eStructure->canManageAccounting() and
			$eStructure->conf(\structure\Feature::class)['hasPdp'] === FALSE
		);

	}

	public static function delegate(\Element $e, string $parentProperty): \Closure {

		return function() use($e, $parentProperty) {

			\structure\StructureLib::connectDatabase($e['structure']);

			// Pas besoin de le re-récupérer si on l'a déjà rempli
			if(count(array_keys($e[$parentProperty]->getArrayCopy())) <= 1) {
				$e[$parentProperty] = InvoicingLib::getById($e[$parentProperty], Invoicing::getMinimumSelection());
			}

			return $e[$parentProperty];

		};

	}

	public static function create(Invoicing $e): void {

		Invoicing::model()->beginTransaction();

			parent::create($e);

			self::afterCreate($e);

		Invoicing::model()->commit();

	}

	public static function afterCreate(Invoicing $e): void {

		if($e['invoice']->empty()) {
			return;
		}

		$eInvoice = \selling\InvoiceLib::getById($e['invoice']['id']);

		// La facture déjà écrite à l'engagement donne sa pièce à la facture électronique qui la transmet : l'import lit
		// la facture électronique à la place de la facture (`preaccounting\InvoiceLib::filterForExport()`), et ne doit pas
		// l'écrire une seconde fois. La condition se pose dans l'écriture, qui ne remplace jamais une pièce déjà posée,
		// sur une facture électronique que la plateforme renvoie en double (`updateAfterDuplicate()`) comme sur une neuve
		if($eInvoice['accountingHash'] !== NULL) {

			Invoicing::model()
				->whereId($e['id'])
				->whereAccountingHash(NULL)
				->update(['accountingHash' => $eInvoice['accountingHash']]);

		}

		\selling\InvoiceLib::associateInvoicing($e);
		\payment\PaymentTransactionLib::associateInvoicing($e);

		// Les règlements de la facture viennent de basculer sur la facture électronique : sans ce recalcul
		// elle resterait à payer, et se verrait proposer un second règlement au rapprochement bancaire
		\payment\PaymentTransactionLib::recalculate($e);

		if(\structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting']) {
			\bank\ReconciliationLib::associateInvoicing($e);
			\preaccounting\SuggestionLib::resetByInvoice($eInvoice);
		}

		// On bloque les modifications de paiement sur les acomptes
		if($eInvoice['profile'] === \selling\Invoice::DEPOSIT) {
			\payment\PaymentTransactionLib::closeAll($e);
		}

	}

	/**
	 * Pose sur cette facture électronique le lien vers le groupe d'écritures qui vient de l'importer à
	 * l'engagement, la pièce de la facture à sa date ; ses règlements gardent leur propre empreinte.
	 * Le retour en arrière passe par OperationLib::replaceAccountingHash().
	 */
	public static function updateAccountingHash(Invoicing $e, string $hash): void {

		$e['accountingHash'] = $hash;

		Invoicing::model()
			->select(['accountingHash'])
			->update($e);

	}

	public static function updateAfterDuplicate(Invoicing $e) {

		$e->expects(['partner', 'partnerId']);

		Invoicing::model()
			->wherePartner($e['partner'])
			->wherePartnerId($e['partnerId'])
			->update($e->extracts(self::PROPERTIES_SYNCHRONIZED));

	}

	/**
	 * Restreint le model à l'écran demandé, achats ou ventes.
	 *
	 * Une facture auto-facturée inverse les rôles : c'est l'acheteur qui l'émet, si bien qu'une
	 * facture reçue peut appartenir aux ventes et réciproquement. La condition n'est donc pas un
	 * simple `whereDirection`, et c'est pourquoi elle est posée une fois et partagée : les
	 * suggestions de recherche doivent porter sur exactement les factures que l'écran montre, sans
	 * quoi elles proposeraient des choix qui ne rendent rien.
	 */
	public static function applyDirection(?string $direction): void {

		if($direction === NULL) {
			return;
		}

		Invoicing::model()->where(self::getDirectionCondition($direction));

	}

	/**
	 * La même règle, à poser soi-même sur le model qu'on interroge.
	 *
	 * ⚠️ Une requête qui joint Invoicing doit passer par ici et non par applyDirection() : une
	 * condition posée sur un model joint ne part jamais dans la requête, `Module::join()` clonant le
	 * model pour n'en garder que la table et le `ON` (`framework/core/Module.php:2107`). L'écran ne
	 * serait alors pas borné du tout, sans aucune erreur.
	 *
	 * @param string $alias Alias de la jointure ('m8'), vide sur une requête partant d'Invoicing.
	 */
	public static function getDirectionCondition(string $direction, string $alias = ''): string {

		// $direction part dans le SQL sans passer par l'échappement du cadriciel : le match le borne
		// aux deux seules valeurs de l'enum et échoue fort sur toute autre.
		$direction = match($direction) {
			Invoicing::IN => Invoicing::IN,
			Invoicing::OUT => Invoicing::OUT,
		};

		return '('.self::getRoleExpression($alias).' = "'.$direction.'")';

	}

	/**
	 * Le rôle commercial d'une facture en SQL : OUT si la structure vend, IN si elle achète, NULL
	 * s'il n'y a pas de facture — auquel cas c'est à l'appelant qui joint de trancher, lui seul
	 * sachant ce qu'il joint. C'est `Invoicing::isSeller()` écrit une fois pour les requêtes.
	 *
	 * Les deux cas nuls sont posés en clair plutôt que laissés à la branche « sinon » d'un `IF`, qui
	 * les ferait dépendre du sens de rédaction du prédicat (contrôle dans `DirectionRole.t.php`).
	 *
	 * @param string $alias Alias de la jointure ('m8'), vide sur une requête partant d'Invoicing.
	 */
	public static function getRoleExpression(string $alias = ''): string {

		// Comme $direction, et pour la même raison : le paramètre part dans le SQL sans passer par
		// l'échappement du cadriciel, sept fois ici. Il ne peut être que vide ou un alias de jointure.
		if($alias !== '' and preg_match('/^m[0-9]+$/', $alias) === 0) {
			throw new \Exception('Alias de jointure invalide : '.$alias);
		}

		$prefix = ($alias === '') ? '' : $alias.'.';
		$selfBilled = implode(', ', InvoicingSetting::SELF_BILLED_TYPE_CODES);

		$isSeller = '('.$prefix.'direction = "'.Invoicing::OUT.'" AND ('.$prefix.'type IS NULL OR '.$prefix.'type NOT IN ('.$selfBilled.')))'
			.' OR ('.$prefix.'direction = "'.Invoicing::IN.'" AND '.$prefix.'type IN ('.$selfBilled.'))';

		// Une facture sans direction est un achat : la structure ne peut pas avoir émis ce qui ne dit
		// pas d'où ça vient.
		return 'IF('.$prefix.'id IS NULL, NULL, IF('.$prefix.'direction IS NULL, "'.Invoicing::IN.'", IF('.$isSeller.', "'.Invoicing::OUT.'", "'.Invoicing::IN.'")))';

	}

	/**
	 * Le sens de l'argent qu'un document appelle, en SQL : vrai quand il nous en rend, faux quand il
	 * nous en réclame. C'est `Invoicing::isIncomingFlow()` écrit une fois pour les requêtes, et
	 * `IncomingFlow.t.php` tient les deux formes d'accord.
	 *
	 * Le rapprochement bancaire la pose sur toutes les factures d'un tiers : la règle ne peut pas
	 * s'évaluer en PHP sans les avoir toutes chargées, et la recopier en ferait une seconde source.
	 *
	 * @param string $alias Alias de la jointure ('m8'), vide sur une requête partant d'Invoicing.
	 */
	public static function getIncomingFlowExpression(string $alias = ''): string {

		// Appelée avant toute concaténation : c'est elle qui valide l'alias avant qu'il ne parte dans
		// le SQL, l'échappement du cadriciel ne s'appliquant pas à une expression écrite à la main.
		$role = self::getRoleExpression($alias);

		$prefix = ($alias === '') ? '' : $alias.'.';
		$isReversed = self::getReversedExpression($alias);

		// Même forme que getRoleExpression() : le cas « pas de facture » est posé en clair, et les deux
		// branches se lisent en regard des deux membres du ternaire de Invoicing::isIncomingFlow().
		return 'IF('.$prefix.'id IS NULL, NULL, IF('.$role.' = "'.Invoicing::OUT.'", NOT '.$isReversed.', '.$isReversed.'))';

	}

	/**
	 * Les factures dont le flux va dans le sens d'un mouvement à rapprocher : une entrée d'argent
	 * appelle une facture de vente ou un avoir d'achat, une sortie l'inverse.
	 *
	 * Le sens ne se déduit pas de la colonne où loge le tiers, qui ne dit que notre rôle : un avoir
	 * inverse le flux de son document, et se cherchait donc en face du mouvement opposé au sien,
	 * c'est à dire nulle part.
	 *
	 * @param bool $isIncoming L'argent entre-t-il, autrement dit le mouvement est-il un crédit.
	 * @param string $alias Alias de la jointure ('m8'), vide sur une requête partant d'Invoicing.
	 */
	public static function getFlowCondition(bool $isIncoming, string $alias = ''): string {

		$incoming = self::getIncomingFlowExpression($alias);

		return $isIncoming ? $incoming : 'NOT '.$incoming;

	}

	/**
	 * Le document rend-il ce que son rôle réclame, en SQL : un avoir par son type, ou par ses totaux
	 * négatifs quand l'émetteur ignore la norme. C'est le `$isReversed` de `Invoicing::isIncomingFlow()`
	 * écrit une fois pour les requêtes, et la moitié « avoir » de `Reconciliation::isCompensation()`.
	 *
	 * Les deux membres rendent faux et non NULL sur une colonne nulle, que `IN` et `<` propagent
	 * sinon : la facture sortirait alors du prédicat comme de sa négation, donc des deux écrans.
	 *
	 * @param string $alias Alias de la jointure ('m8'), vide sur une requête partant d'Invoicing.
	 */
	public static function getReversedExpression(string $alias = ''): string {

		// Valide l'alias avant qu'il ne parte dans le SQL, comme getIncomingFlowExpression().
		self::getRoleExpression($alias);

		$prefix = ($alias === '') ? '' : $alias.'.';
		$creditNote = implode(', ', InvoicingSetting::CREDIT_NOTE_TYPE_CODES);

		return '(('.$prefix.'type IS NOT NULL AND '.$prefix.'type IN ('.$creditNote.')) OR COALESCE('.$prefix.'priceIncludingVat, 0) < 0)';

	}

	/**
	 * Valeurs que l'omnibox propose, relevées sur les factures de l'écran.
	 *
	 * Elles sortent des données et non d'un référentiel : proposer un tiers ou un numéro qui ne
	 * figure sur aucune facture donnerait un choix qui ne rend rien.
	 *
	 * @return array{thirdParties: array<int, string>, numbers: array<int, string>, years: array<int, string>}
	 */
	public static function getSearchCriteria(?string $direction): array {

		self::applyDirection($direction);

		$thirdPartyField = ($direction === Invoicing::IN) ? 'seller' : 'buyer';

		$cInvoicing = Invoicing::model()
			->select([
				'number', 'date',
				$thirdPartyField => ['id', 'name'],
			])
			->whereVisible(TRUE)
			->getCollection();

		$thirdParties = [];
		$numbers = [];
		$years = [];

		foreach($cInvoicing as $eInvoicing) {

			$eThirdParty = $eInvoicing[$thirdPartyField];

			if($eThirdParty->notEmpty()) {
				$thirdParties[$eThirdParty['id']] = $eThirdParty['name'];
			}

			if($eInvoicing['number'] !== NULL) {
				$numbers[$eInvoicing['number']] = $eInvoicing['number'];
			}

			if($eInvoicing['date'] !== NULL) {
				$year = mb_substr($eInvoicing['date'], 0, 4);
				$years[$year] = $year;
			}

		}

		asort($thirdParties);
		arsort($numbers);
		arsort($years);

		return [
			'thirdParties' => $thirdParties,
			'numbers' => $numbers,
			'years' => $years,
		];

	}

	public static function getAll(\Search $search, int $page = 0): array {

		$search->validateSort(['id', 'date', 'priceIncludingVat'], 'date-');

		$direction = $search->get('direction');

		self::applyDirection($direction);

		// L'adresse de la structure est celle du destinataire sur une facture reçue, celle de
		// l'émetteur sur une facture émise : c'est l'autre colonne que celle du filtre par tiers.
		$ownAddressField = ($direction === Invoicing::IN) ? 'buyerElectronicAddress' : 'sellerElectronicAddress';

		if($search->get('state') !== NULL) {
			self::applyState(Invoicing::model(), $search->get('state'));
		}

		$cInvoicing = Invoicing::model()
			->select(Invoicing::getSelection())
			->whereVisible(TRUE)
			// L'adresse est choisie dans une liste, jamais saisie : la comparaison est ancrée à droite
			// du scheme, sans quoi un SIREN nu ramènerait les établissements qui le portent en tête
			// de leur SIRET.
			->where($ownAddressField, 'LIKE', '%:'.$search->get('address'), if: $search->get('address'))
			// Le tiers n'était pas filtré : le champ existait dans la recherche et sur l'écran, mais
			// aucune condition ne le reprenait, si bien que le choisir ne changeait rien à la liste.
			->whereBuyer($search->get('buyer'), if: $search->get('buyer')?->notEmpty())
			->whereSeller($search->get('seller'), if: $search->get('seller')?->notEmpty())
			->whereNumber('LIKE', '%'.$search->get('number').'%', if: $search->get('number'))
			->whereDate('LIKE', '%'.$search->get('date').'%', if: $search->get('date'))
			->option('count')
			// Dans l'ordre des groupes de la liste (InvoicingUi::getList()) : la réception pour un achat, la date de
			// la facture pour une vente, puis l'arrivée chez la PA. Triée sur l'arrivée seule, une facture reçue ou
			// datée un autre jour rouvrait plus bas dans la page un groupe déjà passé.
			// Une vente sans date, un envoi que la PA n'a pas encore rendu ou qu'elle a refusé, passe en tête : MySQL
			// range NULL en dernier sur un tri décroissant, et le rang à reprendre partirait en fin de liste.
			->sort(match($direction) {
				Invoicing::OUT => new \Sql('date IS NULL DESC, date DESC, partnerId DESC'),
				Invoicing::IN => ['createdAt' => SORT_DESC, 'partnerId' => SORT_DESC],
			})
			->getCollection($page * InvoicingSetting::INVOICES_PER_PAGE, InvoicingSetting::INVOICES_PER_PAGE);

		$nInvoicing = Invoicing::model()->found();

		return [$cInvoicing, $nInvoicing];

	}

	/**
	 * Les états que les tuiles de la liste comptent et que sa recherche filtre, par sens : une facture reçue est
	 * à régler, ou en litige ou suspendue ; une facture émise attend son règlement, ou a été refusée ou rejetée.
	 *
	 * @return list<string>
	 */
	public static function getStates(string $direction): array {

		return match($direction) {
			Invoicing::IN => [Invoicing::STATE_AWAITING, Invoicing::STATE_DISPUTE],
			Invoicing::OUT => [Invoicing::STATE_AWAITING, Invoicing::STATE_REFUSED],
		};

	}

	/** Le filtre d'un état de `getStates()`, que la liste et ses tuiles partagent. */
	public static function applyState(InvoicingModel $mInvoicing, string $state): void {

		match($state) {
			Invoicing::STATE_AWAITING => self::applyAwaitingPayment($mInvoicing),
			Invoicing::STATE_DISPUTE => $mInvoicing->wherePdpStatus('IN', [InvoicingSetting::STATUS_DISPUTE, InvoicingSetting::STATUS_SUSPENDED]),
			Invoicing::STATE_REFUSED => $mInvoicing->wherePdpStatus('IN', array_merge([InvoicingSetting::STATUS_REFUSED], InvoicingSetting::REJECTED_STATUSES)),
		};

	}

	/**
	 * Les factures qui attendent un règlement, le pendant SQL de `Invoicing::isPaid()` : ni la plateforme
	 * (`pdpPaymentStatus`) ni Ouvretaferme (`paymentStatus`) ne la disent réglée. Une facture refusée, rejetée,
	 * annulée ou déclarée encaissée n'attend plus rien, et un avoir ne se règle pas. Une facture électronique dit
	 * son avoir par son type (`InvoicingSetting::CREDIT_NOTE_TYPE_CODES`, comme `isCreditNote()`), sur un montant
	 * positif : le signe seul ne le reconnaît pas.
	 */
	public static function applyAwaitingPayment(InvoicingModel $mInvoicing): void {

		$paid = [Invoicing::PAID, Invoicing::OVERPAID];

		$mInvoicing
			->or(
				fn() => $this->wherePdpPaymentStatus(NULL),
				fn() => $this->wherePdpPaymentStatus('NOT IN', $paid)
			)
			->or(
				fn() => $this->wherePaymentStatus(NULL),
				fn() => $this->wherePaymentStatus('NOT IN', $paid)
			)
			->or(
				fn() => $this->wherePdpStatus(NULL),
				fn() => $this->wherePdpStatus('NOT IN', array_merge(InvoicingSetting::CLOSED_STATUSES, InvoicingSetting::REJECTED_STATUSES))
			)
			->or(
				fn() => $this->whereType(NULL),
				fn() => $this->whereType('NOT IN', InvoicingSetting::CREDIT_NOTE_TYPE_CODES)
			)
			// Une facture à zéro ou négative n'attend aucun règlement, quel que soit son type.
			->whereNetPriceIncludingVat('>', 0);

	}

	/**
	 * Le pendant SQL de `Invoicing::getRemainingAmount()`, sur les mêmes trois cas : une facture reçue avec un
	 * reste dû (BT-115, `Invoicing::isReceivedWithAmountDue()`), qui attend ce reste augmenté de l'acompte
	 * (BT-113) et le compte comme réglé ; une facture arrivée réglée (`isPrepaid()`), dont ce qu'elle déclare
	 * réglé fait foi et se retire de son net, ou, au net nul, à qui il ne reste que son reste dû, nul ou
	 * négatif ; toute autre, qui attend son net. Hors du deuxième cas, le plus grand des deux règlements
	 * connus se retire.
	 *
	 * Il rend une chaîne et non un `\Sql` parce qu'il n'est qu'un morceau d'expression : l'appelant le
	 * compose dans la sienne (`SUM(GREATEST(0, …))` de `getFigures()`), qui seule devient un `\Sql`.
	 */
	public static function getRemainingAmountSql(string $alias = ''): string {

		$prefix = ($alias === '') ? '' : $alias.'.';
		$in = Invoicing::model()->format(Invoicing::IN);

		$paymentAmount = 'COALESCE('.$prefix.'paymentAmount, 0)';
		$pdpPaymentAmount = 'COALESCE('.$prefix.'pdpPaymentAmount, 0)';
		$deposit = 'COALESCE('.$prefix.'paymentDepositAmount, 0)';

		return 'CASE'.
			' WHEN '.$prefix.'direction = '.$in.' AND '.$prefix.'amountDueForPayment > 0'.
				' THEN '.$prefix.'amountDueForPayment + '.$deposit.' - GREATEST('.$paymentAmount.' + '.$deposit.', '.$pdpPaymentAmount.')'.
			' WHEN '.$prefix.'amountDueForPayment <= 0 AND '.$prefix.'priceIncludingVat > 0 AND ROUND('.$prefix.'netPriceIncludingVat, 2) = 0'.
				' THEN '.$prefix.'amountDueForPayment'.
			' WHEN '.$prefix.'amountDueForPayment <= 0 AND '.$prefix.'priceIncludingVat > 0'.
				' THEN '.$prefix.'netPriceIncludingVat - COALESCE('.$prefix.'paymentDepositAmount, '.$prefix.'netPriceIncludingVat)'.
			' ELSE '.$prefix.'netPriceIncludingVat - GREATEST('.$paymentAmount.', '.$pdpPaymentAmount.')'.
		' END';

	}

	/**
	 * Les chiffres des tuiles de la liste, sur tout le sens et jamais sur une recherche : pour chaque état de
	 * `getStates()`, le nombre de factures et leur montant. Les factures à régler comptent leur reste à régler
	 * (`getRemainingAmountSql()`), une facture réglée au-delà de son total pour zéro, sans diminuer le reste des
	 * autres. Les autres états comptent le montant TTC que la colonne de la liste affiche (`netPriceIncludingVat`),
	 * pour que la tuile se retrouve en additionnant les lignes qu'elle filtre : une facture en litige ou refusée peut
	 * être réglée, et son reste à zéro ne dirait rien de ce qu'elle engage.
	 *
	 * Les achats à régler mettent à part les prélèvements (`getDirectDebitSql()`), qui n'attendent rien de la
	 * structure : `number` et `due` comptent ce qu'elle paie elle-même, `debitUpcoming` et `debitOverdue` les
	 * prélèvements selon que leur échéance est passée ou non, à zéro sur les autres tuiles. Le filtre de la tuile
	 * les montre tous.
	 *
	 * @return array<string, array{number: int, due: float, debitUpcoming: array{number: int, due: float}, debitOverdue: array{number: int, due: float}}>
	 */
	public static function getFigures(string $direction): array {

		$figures = [];

		foreach(self::getStates($direction) as $state) {

			// Les conditions se choisissent par un if : le sens et l'état ne composent jamais le SQL, même par un ternaire
			$debit = 'FALSE';
			$amount = 'netPriceIncludingVat';

			if($state === Invoicing::STATE_AWAITING) {

				$amount = 'GREATEST(0, '.self::getRemainingAmountSql().')';

				if($direction === Invoicing::IN) {
					$debit = self::getDirectDebitSql();
				}

			}

			$overdue = 'paymentDueDate < '.Invoicing::model()->format(\Clock::date());

			$mInvoicing = Invoicing::model();
			$mInvoicing->where(self::getDirectionCondition($direction));
			self::applyState($mInvoicing, $state);

			$eInvoicing = $mInvoicing
				->select([
					'number' => new \Sql('COALESCE(SUM(NOT ('.$debit.')), 0)', 'int'),
					'due' => new \Sql('COALESCE(SUM(IF('.$debit.', 0, '.$amount.')), 0)', 'float'),
					'debitUpcomingNumber' => new \Sql('COALESCE(SUM(('.$debit.') AND NOT COALESCE('.$overdue.', FALSE)), 0)', 'int'),
					'debitUpcomingDue' => new \Sql('COALESCE(SUM(IF(('.$debit.') AND NOT COALESCE('.$overdue.', FALSE), '.$amount.', 0)), 0)', 'float'),
					'debitOverdueNumber' => new \Sql('COALESCE(SUM(('.$debit.') AND COALESCE('.$overdue.', FALSE)), 0)', 'int'),
					'debitOverdueDue' => new \Sql('COALESCE(SUM(IF(('.$debit.') AND COALESCE('.$overdue.', FALSE), '.$amount.', 0)), 0)', 'float'),
				])
				->whereVisible(TRUE)
				->get();

			$figures[$state] = [
				'number' => $eInvoicing['number'],
				'due' => $eInvoicing['due'],
				'debitUpcoming' => ['number' => $eInvoicing['debitUpcomingNumber'], 'due' => $eInvoicing['debitUpcomingDue']],
				'debitOverdue' => ['number' => $eInvoicing['debitOverdueNumber'], 'due' => $eInvoicing['debitOverdueDue']],
			];

		}

		return $figures;

	}

	/**
	 * La condition SQL d'un achat à régler qui sera prélevé, sur la règle de `fillPaymentMeans()` que la liste
	 * affiche : les modes de ses règlements, tous des prélèvements, sinon le moyen qu'annonce l'émetteur (BT-81)
	 * quand la structure a le mode prélèvement. Une facture que la liste dit « Virement » ne compte donc jamais
	 * comme prélèvement.
	 *
	 * Les règlements vivent dans la base commune et les factures dans celle de la structure : ils se lisent à part,
	 * bornés aux factures à régler, puis entrent dans la condition par leurs identifiants.
	 */
	private static function getDirectDebitSql(): string {

		$eStructure = \structure\Structure::getConnected();

		$mInvoicing = Invoicing::model();
		$mInvoicing->where(self::getDirectionCondition(Invoicing::IN));
		self::applyAwaitingPayment($mInvoicing);

		$invoicingIds = $mInvoicing
			->whereVisible(TRUE)
			->getColumn('id');

		$paidByIds = [];
		$debitedIds = [];

		if($invoicingIds !== []) {

			$cPayment = \payment\Payment::model()
				->select([
					'invoicing',
					'method' => ['fqn'],
				])
				->whereStructure($eStructure)
				->whereInvoicing('IN', $invoicingIds)
				->getCollection();

			foreach($cPayment as $ePayment) {

				if($ePayment['method']->empty()) {
					continue;
				}

				$invoicingId = $ePayment['invoicing']['id'];
				$isDebit = ($ePayment['method']['fqn'] === \payment\MethodLib::DIRECT_DEBIT);

				$debitedIds[$invoicingId] = (($debitedIds[$invoicingId] ?? TRUE) and $isDebit);
				$paidByIds[$invoicingId] = $invoicingId;

			}

		}

		$debitedIds = array_keys(array_filter($debitedIds));

		$conditions = [];

		if($debitedIds !== []) {
			$conditions[] = 'id IN ('.implode(', ', $debitedIds).')';
		}

		if(\payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::DIRECT_DEBIT)->notEmpty()) {

			$codes = array_map(
				fn($code) => Invoicing::model()->format((string)$code),
				array_keys(InvoicingSetting::PAYMENT_MEANS_METHODS, \payment\MethodLib::DIRECT_DEBIT, TRUE)
			);

			$conditions[] = '('.
				($paidByIds === [] ? '' : 'id NOT IN ('.implode(', ', $paidByIds).') AND ').
				'COALESCE(JSON_UNQUOTE(JSON_EXTRACT(raw, \'$.payment_instructions.payment_means_type_code\')) IN ('.implode(', ', $codes).'), FALSE)'.
			')';

		}

		return ($conditions === []) ? 'FALSE' : '('.implode(' OR ', $conditions).')';

	}

	/**
	 * Repère les factures émises dont l'envoi est en cours (`isSending`) : la PA n'en a pas encore
	 * rendu le contenu, donc ni date ni tiers, et ne leur a donné aucun statut au-delà des étapes de
	 * l'envoi. C'est le squelette posé à l'envoi par le connecteur de la plateforme, puis le même
	 * squelette quand une première synchronisation n'a rendu que l'événement de dépôt.
	 *
	 * Passé SENDING_DELAY, l'envoi n'est plus dit en cours (`isSendWaiting` tombe). Une facture à
	 * laquelle la PA n'a encore donné aucun statut est alors dite non confirmée (`isSendStalled`) ;
	 * celle qui porte une étape de l'envoi l'a été, et son statut reprend sa place.
	 *
	 * Une facture en erreur n'est jamais en cours d'envoi : un rejet ou un refus arrive sur une facture
	 * que la PA ne complétera pas, et l'écran doit le montrer tel quel.
	 */
	public static function fillSending(\Collection $cInvoicing): void {

		$stalledBefore = \Clock::shift('- '.InvoicingSetting::SENDING_DELAY.' seconds');

		foreach($cInvoicing as $eInvoicing) {

			$eInvoicing['isSending'] = (
				$eInvoicing['direction'] === Invoicing::OUT and
				$eInvoicing['status'] !== Invoicing::ERROR and
				($eInvoicing['status'] === Invoicing::WAITING or $eInvoicing['date'] === NULL) and
				($eInvoicing['pdpStatus'] === NULL or in_array($eInvoicing['pdpStatus'], InvoicingSetting::SENDING_STATUSES))
			);

			$isOld = (strtotime($eInvoicing['createdAt']) < $stalledBefore);

			$eInvoicing['isSendWaiting'] = ($eInvoicing['isSending'] and $isOld === FALSE);

			$eInvoicing['isSendStalled'] = (
				$eInvoicing['isSending'] and
				$isOld and
				$eInvoicing['pdpStatus'] === NULL
			);

		}

	}

	/**
	 * Le moyen de paiement connu d'une facture, en modes de règlement de la structure : ceux de ses règlements,
	 * sinon, sur une facture émise, ceux des règlements de sa facture de vente, sinon celui que dit le fichier
	 * (BT-81). Le règlement prime : le rapprochement remplace le règlement prévu par le règlement réel, dont le
	 * mode peut différer de l'annonce.
	 *
	 * Sur une facture émise, la facture de vente passe avant le BT-81 : Ouvretaferme écrit ce code d'après ses
	 * règlements au moment de l'émission (`UblBuilderLib::getPaymentMeansCode()`), l'omet pour un virement, un effet
	 * de commerce ou des modes mêlés, et ne le récrit pas quand un règlement s'ajoute ensuite. Un règlement échoué
	 * n'y entre pas, comme dans ce code.
	 */
	public static function fillPaymentMeans(\Collection $cInvoicing): void {

		$eStructure = \structure\Structure::getConnected();

		$invoiceIds = [];

		foreach($cInvoicing as $eInvoicing) {
			if($eInvoicing['direction'] === Invoicing::OUT and $eInvoicing['invoice']->notEmpty()) {
				$invoiceIds[] = $eInvoicing['invoice']['id'];
			}
		}

		$cPaymentByInvoice = ($invoiceIds === []) ? new \Collection() : \payment\Payment::model()
			->select([
				'id', 'invoice',
				'method' => \payment\Method::getSelection(),
			])
			->whereStructure($eStructure)
			->whereInvoice('IN', $invoiceIds)
			->whereStatus('!=', \payment\Payment::FAILED)
			->sort(['id' => SORT_ASC])
			->getCollection(index: ['invoice', 'id']);

		foreach($cInvoicing as $eInvoicing) {

			$cMethod = self::getPaymentMethods($eInvoicing['cPayment']);

			if(
				$cMethod->empty() and
				$eInvoicing['direction'] === Invoicing::OUT and
				$eInvoicing['invoice']->notEmpty() and
				$cPaymentByInvoice->offsetExists($eInvoicing['invoice']['id'])
			) {
				$cMethod = self::getPaymentMethods($cPaymentByInvoice[$eInvoicing['invoice']['id']]);
			}

			$fqn = $eInvoicing->getPaymentMeansMethod();

			if($cMethod->empty() and $fqn !== NULL) {

				$eMethod = \payment\MethodLib::getByFqn($eStructure, $fqn);

				if($eMethod->notEmpty()) {
					$cMethod[$eMethod['id']] = $eMethod;
				}

			}

			$eInvoicing['cMethodKnown'] = $cMethod;

		}

	}

	private static function getPaymentMethods(\Collection $cPayment): \Collection {

		$cMethod = new \Collection();

		foreach($cPayment as $ePayment) {
			if($ePayment['method']->notEmpty()) {
				$cMethod[$ePayment['method']['id']] = $ePayment['method'];
			}
		}

		return $cMethod;

	}

	public static function getExport(int $year): array {

		$cInvoicing = Invoicing::model()
			->select([
				'id',
				'direction', 'type', 'number',
				'buyer' => ['name', 'legalName', 'siren', 'vatNumber'],
				'seller' => ['name', 'legalName', 'siren', 'vatNumber'],
				'buyerElectronicAddress', 'sellerElectronicAddress',
				'date', 'paymentDueDate',
				'paymentStatus', 'pdpStatus',
				'priceExcludingVat', 'priceIncludingVat', 'vat', 'vatByRate',
				'cPayment' => \payment\PaymentTransactionLib::delegateByInvoicing(),
			])
			->whereVisible(TRUE)
			->where('EXTRACT(YEAR FROM date) = '.$year)
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$vatRates = $cInvoicing->reduce(function($eInvoicing, $vatRates) {

			if($eInvoicing['vatByRate']) {
				return array_merge($vatRates, array_column($eInvoicing['vatByRate'], 'vatRate'));
			} else {
				return $vatRates;
			}

		}, []);

		$vatRates = array_unique($vatRates);
		sort($vatRates);

		$data = $cInvoicing->makeArray(function(Invoicing $eInvoicing) use($vatRates) {

			$eThirdParty = InvoicingUi::getThirdPartyCounterpart($eInvoicing);

			$data = [
				$eInvoicing->isSeller() ? 'sale' : 'purchase',
				$eInvoicing['number'] ?? '',
				$eInvoicing['type'] ?? '',
				$eThirdParty->notEmpty() ? $eThirdParty['name'] : '',
				$eThirdParty->notEmpty() ? ($eThirdParty['legalName'] ?? '') : '',
				$eThirdParty->notEmpty() ? ($eThirdParty['siren'] ?? '') : '',
				$eThirdParty->notEmpty() ? ($eThirdParty['vatNumber'] ?? '') : '',
				$eInvoicing->isSeller() ? ($eInvoicing['buyerElectronicAddress'] ?? '') : ($eInvoicing['sellerElectronicAddress'] ?? ''),
				\util\DateUi::numeric($eInvoicing['date']),
				$eInvoicing['paymentDueDate'] === NULL ? '' : \util\DateUi::numeric($eInvoicing['paymentDueDate']),
				$eInvoicing['cPayment']->empty() ? '' : $eInvoicing['cPayment']->first()['method']['name'],
				$eInvoicing['paymentStatus'] ?? '',
				$eInvoicing['pdpStatus'] ?? '',
				\util\TextUi::csvNumber($eInvoicing['priceExcludingVat']),
			];

			if($vatRates) {

				$vatList = [];
				foreach($eInvoicing['vatByRate'] ?? [] as ['vat' => $vat, 'vatRate' => $vatRate]) {
					$vatList[(string)$vatRate] = $vat;
				}

				foreach($vatRates as $vatRate) {
					$data[] = isset($vatList[(string)$vatRate]) ? \util\TextUi::csvNumber($vatList[(string)$vatRate]) : '';
				}

				$data[] = \util\TextUi::csvNumber($eInvoicing['priceIncludingVat']);

			}

			$data[] = \Lime::getUrl().InvoicingUi::url($eInvoicing);

			return $data;

		});

		return [$data, $vatRates];

	}

	public static function getByPartnerId(int $partnerId, int $partner): Invoicing {

		return Invoicing::model()
			->select(Invoicing::getSelection())
			->wherePartnerId($partnerId)
			->wherePartner($partner)
			->get();

	}

	/**
	 * Les factures de la structure connectée dans un sens, avec leur vendeur et leurs lignes : une seule si
	 * `$eInvoicing` est posée, toutes sinon.
	 */
	public static function getByDirection(string $direction, Invoicing $eInvoicing = new Invoicing()): \Collection {

		return Invoicing::model()
			->select([
				'id', 'direction', 'type',
				'seller' => ['siren', 'name', 'legalName'],
				'cLine' => Line::model()
					->select(['id', 'subtype', 'name'])
					->sort(['id' => SORT_ASC])
					->delegateCollection('invoicing'),
			])
			->whereId($eInvoicing, if: $eInvoicing->notEmpty())
			->whereDirection($direction)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les factures reçues que la structure voit, dont la vue « Achats » des justificatifs montre les plus
	 * récentes avec les justificatifs d'achat (AC-3).
	 */
	public static function applyReceived(InvoicingModel $mInvoicing): InvoicingModel {

		return $mInvoicing
			->whereDirection(Invoicing::IN)
			->whereVisible(TRUE);

	}

	/**
	 * Les `$number` dernières reçues de `$mInvoicing`, avec ce qu'une ligne de liste en montre : le vendeur,
	 * le numéro, la date du document et celle de la réception, le montant.
	 */
	public static function getReceived(InvoicingModel $mInvoicing, int $number): \Collection {

		return $mInvoicing
			->select([
				'id', 'type', 'number', 'date', 'priceIncludingVat', 'createdAt',
				'seller' => ['name'],
			])
			->sort([
				'createdAt' => SORT_DESC,
				'id' => SORT_DESC
			])
			->getCollection(0, $number, index: 'id');

	}

	public static function getAcceptByStatus(string $status): string {

		return match($status) {
			\invoicing\InvoicingSetting::STATUS_CASHED => 'acceptCashed',
			\invoicing\InvoicingSetting::STATUS_SUPPORTED => 'acceptSupport',
			\invoicing\InvoicingSetting::STATUS_PAYMENT_SENT => 'acceptPaymentSent',
			\invoicing\InvoicingSetting::STATUS_REFUSED => 'acceptRefuse',
			\invoicing\InvoicingSetting::STATUS_DISPUTE => 'acceptDispute',
			\invoicing\InvoicingSetting::STATUS_APPROVED => 'acceptApprove',
			\invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY => 'acceptApprove',
			\invoicing\InvoicingSetting::STATUS_SUSPENDED => 'acceptSuspend',
			\invoicing\InvoicingSetting::STATUS_COMPLETED => 'acceptComplete',
			\invoicing\InvoicingSetting::STATUS_CANCELED => 'acceptCancel',
		};

	}

	/**
	 * Les étapes du cycle de vie d'une facture électronique, dans l'ordre où elles se lisent : chacune
	 * dit son statut, les détails de l'événement qui l'a atteinte, sa date et son état (`done`, `warning`
	 * pour un encaissement que la plateforme ne dit pas payé, vide pour une étape à venir). Les étapes
	 * facultatives ne figurent que si un événement les a atteintes, et rien ne suit un statut de clôture.
	 *
	 * @return list<array{status: string, details: array, date: ?string, sortAt: ?string, class: string}>
	 */
	public static function getStatusSteps(Invoicing $eInvoicing): array {

		$eInvoicing->expects(['direction', 'cEvent', 'pdpPaymentStatus', 'pdpPaidAt', 'date']);

		$order = array_unique(match($eInvoicing['direction']) {
			Invoicing::IN => array_merge([InvoicingSetting::STATUS_RECEIVED, InvoicingSetting::STATUS_APPROVED, InvoicingSetting::STATUS_SUPPORTED, InvoicingSetting::STATUS_PAYMENT_SENT], InvoicingSetting::CLOSED_STATUSES),
			Invoicing::OUT => array_merge([InvoicingSetting::STATUS_SENT, InvoicingSetting::STATUS_RECEIVED, InvoicingSetting::STATUS_AVAILABLE, InvoicingSetting::STATUS_APPROVED, InvoicingSetting::STATUS_SUPPORTED, InvoicingSetting::STATUS_PAYMENT_SENT], InvoicingSetting::CLOSED_STATUSES),
		});

		$foundClosedStatus = FALSE;
		$steps = [];

		foreach($order as $status) {

			$cEvent = $eInvoicing['cEvent']->find(fn($e) => $e['statusCode'] === $status);

			if((in_array($status, InvoicingSetting::FACULTATIVE_STATUSES) and $cEvent->empty()) or $foundClosedStatus) {
				continue;
			}

			if(in_array($status, InvoicingSetting::CLOSED_STATUSES) and $cEvent->notEmpty()) {
				$foundClosedStatus = TRUE;
			}

			$eEvent = $cEvent->first() ?? new Event();

			if($eEvent->notEmpty()) {
				$class = ($status !== InvoicingSetting::STATUS_CASHED or $eInvoicing['pdpPaymentStatus'] === Invoicing::PAID) ? 'done' : 'warning';
				$date = $eEvent['createdAt'];
				$sortAt = $eEvent['createdAt'];
			} else if($status === InvoicingSetting::STATUS_CASHED and $eInvoicing->isPrepaid()) {
				// Aucun événement ne viendra dire un règlement antérieur à la facture. Il se date donc
				// de celle-ci, mais ne se range pas avec elle : cette date le ferait passer devant le dépôt.
				$class = 'done';
				$date = $eInvoicing['pdpPaidAt'] ?? $eInvoicing['date'];
				$sortAt = NULL;
			} else {
				$class = '';
				$date = NULL;
				$sortAt = NULL;
			}

			$steps[] = [
				'status' => $status,
				'details' => $eEvent['details'] ?? [],
				'reason' => $eEvent['reason'] ?? NULL,
				'date' => $date,
				'sortAt' => $sortAt,
				'class' => $class
			];

		}

		// Les étapes horodatées par un événement se rangent par date, les autres restent dans l'ordre
		// du cycle de vie, à la suite : le suivi n'est ainsi jamais percé.
		usort($steps, function($step1, $step2) {

			if($step1['sortAt'] !== NULL and $step2['sortAt'] === NULL) {
				return -1;
			}
			if($step1['sortAt'] === NULL and $step2['sortAt'] !== NULL) {
				return 1;
			}
			if($step1['sortAt'] !== NULL and $step2['sortAt'] !== NULL) {
				return $step1['sortAt'] <=> $step2['sortAt'];
			}

			// Deux étapes sans date sont équivalentes : rendre autre chose que 0 revient à dire que
			// chacune suit l'autre, et usort réordonne alors à sa guise. Le tri étant stable, le 0
			// leur conserve l'ordre de $order, celui du cycle de vie.
			return 0;
		});

		return $steps;

	}

	/**
	 * Les passages en comptabilité d'une facture électronique sans vente, un par groupe d'écritures : celui
	 * de chaque règlement, et celui de la facture à l'engagement. Chacun est daté par la première écriture
	 * de son groupe et signé par son auteur, comme l'historique d'une facture de vente
	 * (`preaccounting\InvoiceHistoryLib`). Un groupe qui n'a plus d'écriture ne donne rien, la ligne ne
	 * menant qu'à ce que la facture porte encore.
	 *
	 * @return list<array{fqn: string, hash: string, date: string, user: \user\User}>
	 */
	public static function getAccountingHistory(Invoicing $eInvoicing): array {

		$eInvoicing->expects(['cPayment', 'accountingHash']);

		$hashes = [];

		foreach(array_unique(array_filter($eInvoicing['cPayment']->getColumn('accountingHash'))) as $hash) {
			$hashes[$hash] = \preaccounting\InvoiceHistoryLib::PAYMENT;
		}

		if($eInvoicing['accountingHash'] !== NULL) {
			$hashes[$eInvoicing['accountingHash']] = \preaccounting\InvoiceHistoryLib::INVOICE;
		}

		$operations = \journal\OperationLib::getFirstByHashes(array_keys($hashes));

		$cUser = \user\UserLib::getByIds(array_filter(array_column($operations, 'user')), ['id', 'firstName', 'lastName'], index: 'id');

		$history = [];

		foreach($operations as $hash => $operation) {

			$history[] = [
				'fqn' => $hashes[$hash],
				'hash' => $hash,
				'date' => $operation['date'],
				// Un compte supprimé (user\DropLib::delete()) emporte sa ligne et laisse ses écritures
				'user' => ($operation['user'] !== NULL and $cUser->offsetExists($operation['user'])) ? $cUser[$operation['user']] : new \user\User(),
			];

		}

		usort($history, fn(array $entry1, array $entry2) => strcmp($entry1['date'], $entry2['date']));

		return $history;

	}

	/**
	 * @param ?array $attachment La pièce jointe telle que `$_FILES` la décrit, enregistrée une fois l'état de la facture
	 * accepté : un refus ne laisse aucun fichier au stockage.
	 * @param ?string $accept Le portail du geste, plus étroit que celui du statut (`getAcceptByStatus()`) quand
	 * le même statut part aussi d'un règlement : `acceptSendPayment`.
	 * @param bool $afterCommit L'événement est enregistré dans la transaction de l'appelant et ne part qu'à son commit :
	 * un geste qui en déclare plusieurs et lève après le premier n'en laisse aucun chez la plateforme sans trace ici.
	 * @param bool $waitConnection Sans connexion valide, expirée ou injoignable, l'événement se met en file au lieu de
	 * refuser le geste, et part quand la connexion revient (`OutgoingEventLib::scheduleRetry()`). Réservé à ce que
	 * personne ne peut refaire après s'être reconnecté : un règlement qu'un tiers dit payé.
	 */
	public static function addEvent(Invoicing $eInvoicing, string $status, array $options = [], ?array $attachment = NULL, \payment\Payment $ePayment = new \payment\Payment(), bool $afterCommit = FALSE, ?string $accept = NULL, bool $waitConnection = FALSE): OutgoingEvent {

		$accept ??= self::getAcceptByStatus($status);

		$unreachable = FALSE;

		try {
			$connected = PlatformLib::isConnected();
		} catch(PlatformUnreachableException $exception) {

			if($waitConnection === FALSE) {
				throw $exception;
			}

			$connected = FALSE;
			$unreachable = TRUE;

		}

		$eInvoicing->validate($accept);

		// Lever et non rendre : un règlement appelle ici dans sa transaction, et seule une exception
		// empêche son commit, comme le validate() du dessus.
		if($connected === FALSE and $waitConnection === FALSE) {
			throw new \FailAction('invoicing\Event::expired');
		}

		$reason = ($options['reason'] ?? NULL);
		$reasons = new EventUi()->getReasonsByStatus($status);

		if(empty($reasons) === FALSE and in_array($reason, array_column($reasons, 'value')) === FALSE) {
			\Fail::log('Invoicing::reason.notAllowed');
			return new OutgoingEvent();
		}

		Invoicing::model()->beginTransaction();

			// Deux gestes postés ensemble passent tous deux le validate() du dessus, lu hors du verrou. Le verrou
			// sur la facture les range à la suite, et le second relit ce que le premier a mis en file.
			$eInvoicingLocked = Invoicing::model()
				->select('pdpPendingStatus')
				->whereId($eInvoicing)
				->getForUpdate();

			$eInvoicing['pdpPendingStatus'] = $eInvoicingLocked['pdpPendingStatus'];
			$eInvoicing['cOutgoingEventPending'] = OutgoingEventLib::getPendingByInvoicingForUpdate($eInvoicing);

			// Un règlement ne se déclare qu'une fois : un second chemin qui le dit payé pendant que son encaissement attend
			// en file, ou après son envoi, ne le remet pas en file
			if($ePayment->notEmpty() and OutgoingEventLib::existsByPaymentForUpdate($eInvoicing, $ePayment)) {
				Invoicing::model()->commit();
				return new OutgoingEvent();
			}

			// Rien n'est encore écrit : un rollBack() annulerait aussi la transaction de l'appelant
			$eInvoicing->validate($accept, onFail: function(?string $test) use($eInvoicing) {
				Invoicing::model()->commit();
				throw new \NotExpectedAction($eInvoicing, error: 'can not validate '.$test);
			});

			$attachmentHash = NULL;
			$attachmentFilename = NULL;

			if($attachment !== NULL) {

				try {
					['hash' => $attachmentHash, 'filename' => $attachmentFilename] = EventLib::storeAttachment($attachment);
				} catch(\FailAction $action) {
					Invoicing::model()->commit();
					throw $action;
				}

			}

			// Sans connexion valide, le partenaire de l'événement est celui de la facture, que `$accept` a vérifié
			$eOutgoingEvent = OutgoingEventLib::save($eInvoicing, $status, $options, $attachmentHash, $attachmentFilename, $ePayment, $connected ? NULL : $eInvoicing['partner']);

			// Une connexion expirée attend la structure ; une plateforme qui ne répond pas, la tâche de la file, qui la
			// redemande (`OutgoingEventLib::dispatch()`)
			if($connected === FALSE and $unreachable === FALSE) {
				OutgoingEventLib::waitConnection($eOutgoingEvent);
			}

		Invoicing::model()->commit();

		$eStructure = \structure\Structure::getConnected();

		$dispatch = function() use($eOutgoingEvent, $eStructure, $eInvoicing, $status, $connected) {

			// Sans connexion, rien ne part : la tâche de la file repasse, et la reconnexion la repose
			if($connected) {
				$sent = OutgoingEventLib::dispatch($eOutgoingEvent, $eStructure);
			} else {
				$sent = FALSE;
				OutgoingEventLib::scheduleRetry($eStructure);
			}

			\securing\LogLib::createByValues(
				$sent ? \securing\LogSetting::EVENT_INVOICING_EVENT_SENT : \securing\LogSetting::EVENT_INVOICING_EVENT_WAITING,
				['invoicing' => $eInvoicing, 'status' => $status]
			);

			if($connected) {
				PlatformLib::synchronizeWithoutFail($eStructure);
			}

		};

		if($afterCommit) {

			// Rien n'en sort en exception : la transaction est déjà validée, et `Module::afterCommit()` ferait échouer
			// un geste écrit. L'événement reste en base à l'état où l'envoi l'a laissé, et la file des événements le
			// rejoue (`OutgoingEventLib::retryPending()`)
			OutgoingEvent::model()->afterCommit(NULL, function() use($dispatch) {

				try {
					$dispatch();
				} catch(\Throwable $exception) {
					\dev\ErrorPhpLib::handleException($exception);
				}

			});

		} else {
			$dispatch();
		}

		return $eOutgoingEvent;

	}

	public static function downloadUbl(Invoicing $eInvoicing): ?string {

		return $eInvoicing['rawUbl'];

	}

	public static function countByDirection(): \Collection {

		return Invoicing::model()
			->select(['direction', 'total' => new \Sql('COUNT(*)', 'int')])
			->group(['direction'])
			->getCollection(index: 'direction');

	}

	public static function existsByDirection(string $direction): bool {

		return Invoicing::model()
			->where(self::getDirectionCondition($direction))
			->exists();

	}

	public static function getPdfContent(Invoicing $eInvoicing): ?string {

		if($eInvoicing['generation'] === Invoicing::SUCCESS) {

			$content = PdfLib::getContentByInvoicing($eInvoicing);

			// Un fichier absent du disque se refait comme au premier rendu, la facture portant de quoi le refaire
			if($content !== NULL) {
				return $content;
			}

		}

		self::generatePdf($eInvoicing);

		return PdfLib::getContentByPdf($eInvoicing['content']);

	}

	public static function generatePdf(Invoicing $eInvoicing): void {

		// Une facture reçue, ou émise sans facture de vente en face car déposée sur le portail de la
		// PA, garde le PDF que son émetteur en a fait, s'il en a fait un. Sinon, la PA n'a que son
		// propre rendu à servir, et c'est le nôtre qui le remplace.
		$fromPartner = ($eInvoicing['direction'] === Invoicing::IN or $eInvoicing['invoice']->empty());

		$content = $fromPartner ? PlatformLib::getIssuerPdf($eInvoicing) : NULL;

		$content ??= PdfLib::build(\structure\StructureUi::urlConnected('/invoicing/pdf:get').'&id='.$eInvoicing['id']);

		$ePdfContent = PdfLib::generateDocument($content);

		Invoicing::model()->beginTransaction();

			$eInvoicing['content'] = $ePdfContent;

			$eInvoicing['generation'] = Invoicing::SUCCESS;
			$eInvoicing['generationAt'] = new \Sql('NOW()');

			self::update($eInvoicing, ['content', 'generation', 'generationAt']);

		Invoicing::model()->commit();

	}

	/**
	 * Resynchronise une facture encore incomplète à l'affichage de sa page, en la rafraîchissant
	 * sur place. Une facture qui reste incomplète chez la PA rappellerait l'API à chaque affichage :
	 * on ne retente donc pas plus d'une fois toutes les SYNCHRONIZE_VISIT_DELAY secondes.
	 */
	public static function synchronizeOnVisit(\structure\Structure $eStructure, Invoicing $eInvoicing): void {

		// Sans plateforme, rien à redemander : la fiche garde l'état que la base connaît.
		if($eInvoicing->acceptSynchronize() === FALSE or PlatformLib::exists() === FALSE) {
			return;
		}

		// Cette méthode est branchée sur applyElement() : elle précède l'affichage de la fiche comme le
		// téléchargement du PDF et de l'UBL, qui n'ont eux rien à demander à la PA. Une PA muette ne
		// doit donc rien empêcher, l'élément gardant l'état que la base connaît.
		// Le verrou est posé avant l'appel (\Cache::lock() fait add() puis exécute) : il survit à
		// l'échec, et c'est voulu, sans quoi chaque affichage repartirait pour un délai d'attente.
		try {

			\Cache::redis()->lock(
				'invoicing-synchronize-'.$eStructure['id'].'-'.$eInvoicing['id'],
				function() use($eStructure, $eInvoicing) {

					PlatformLib::synchronizeInvoice($eStructure, $eInvoicing['partnerId']);

					// Si je fais directement $eInvoicing = InvoicingLib::getById($eInvoicing['id']), l'objet n'est pas modifié.
					$eInvoicing->merge(self::getById($eInvoicing['id'])->extracts(InvoicingElement::getSelection()));

				},
				fn() => NULL,
				InvoicingSetting::SYNCHRONIZE_VISIT_DELAY
			);

		} catch(PlatformUnreachableException) {
			// Rien à reprendre : la tâche de resynchronisation repassera sur la facture.
		}

	}

	/**
	 * Pousse la tâche de resynchronisation (cf. self::synchronizeByTask()).
	 *
	 * À appeler dès qu'une facture est laissée dans un état incomplet, sans quoi rien ne la reprend :
	 * ni le balayage du listing de la plateforme (PlatformLib::synchronize()), qui saute les factures
	 * déjà connues, ni la tâche, qui s'arrête dès qu'il ne reste plus rien à reprendre. Ne resterait
	 * alors que la visite manuelle de la fiche (self::synchronizeOnVisit()).
	 */
	public static function scheduleSynchronization(\structure\Structure $eStructure): void {

		\queue\QueueLib::push($eStructure['id'], self::SYNCHRONIZE, $eStructure['id']);

	}

	/**
	 * Revient tant qu'une facture reste incomplète : synchronize() ne la redemande qu'après
	 * SYNCHRONIZE_CRON_DELAY, et le report de la même durée la retrouve échue.
	 *
	 * Quand il ne reste que des factures non lues, redemandées après UNREAD_RETRY_DELAY seulement, la
	 * tâche revient à la plus proche de leurs échéances : un retour toutes les SYNCHRONIZE_CRON_DELAY
	 * secondes ouvrirait la base de la structure douze fois par heure pendant UNREAD_RETRY_DAYS jours
	 * pour rien. Un squelette envoyé entre-temps n'attend pas ce report : scheduleSynchronization()
	 * remet la tâche à maintenant (\queue\QueueLib::push()).
	 */
	public static function synchronizeByTask(\queue\Task $eTask): void {

		$eStructure = \structure\StructureLib::getById($eTask['reference']);

		if($eStructure->empty()) {
			return;
		}

		// Sans plateforme, la tâche se terminerait en se reportant sans fin.
		if(PlatformLib::exists() === FALSE) {
			return;
		}

		\structure\StructureLib::connectDatabase($eStructure);

		// La file sert ses tâches depuis un processus d'une heure, dont le cache garderait le partenaire
		// qu'une reconnexion a invalidé depuis.
		PlatformLib::forget($eStructure);

		self::synchronize($eStructure);

		if(
			self::whereNotSynchronized(Invoicing::model())
				->whereStatus('!=', Invoicing::ERROR)
				->count() > 0
		) {
			throw new \queue\TaskPostponed('invoices left incomplete', (int)ceil(InvoicingSetting::SYNCHRONIZE_CRON_DELAY / 60));
		}

		$synchronizedAt = self::whereNotSynchronized(Invoicing::model())
			->whereStatus(Invoicing::ERROR)
			->getValue(new \Sql('MIN(synchronizedAt)'));

		if($synchronizedAt !== NULL) {

			$delay = max(
				InvoicingSetting::SYNCHRONIZE_CRON_DELAY,
				strtotime($synchronizedAt) + InvoicingSetting::UNREAD_RETRY_DELAY - \Clock::timestamp()
			);

			throw new \queue\TaskPostponed('invoices left unread', (int)ceil($delay / 60));

		}

	}

	/**
	 * Restreint aux factures dont la synchronisation n'est pas allée à son terme : squelette sans
	 * numéro (status WAITING) ou facture arrivée incomplète (pas de date), dont le statut PA ne rend
	 * pas la redemande inutile. Une facture non lue (status ERROR) n'est retenue que pendant
	 * InvoicingSetting::UNREAD_RETRY_DAYS après sa pose. Pendant SQL de Invoicing::acceptSynchronize().
	 */
	public static function whereNotSynchronized(InvoicingModel $mInvoicing): InvoicingModel {

		$unsynchronizableStatuses = implode(', ', array_map(
			fn(string $status) => $mInvoicing->format($status),
			InvoicingSetting::UNSYNCHRONIZABLE_STATUSES
		));

		return $mInvoicing
			->where('pdpStatus IS NULL OR pdpStatus NOT IN ('.$unsynchronizableStatuses.')')
			->or(
				fn() => $this->whereStatus(Invoicing::WAITING),
				fn() => $this->whereDate(NULL)
			)
			->or(
				fn() => $this->whereStatus('!=', Invoicing::ERROR),
				fn() => $this->where(new \Sql('createdAt > SUBDATE(NOW(), INTERVAL '.InvoicingSetting::UNREAD_RETRY_DAYS.' DAY)'))
			);

	}

	public static function whereAlive(InvoicingModel $mInvoicing): InvoicingModel {

		return $mInvoicing->where(self::getAliveCondition($mInvoicing));

	}

	private static function getAliveCondition(InvoicingModel $mInvoicing): string {

		$deadStatuses = implode(', ', array_map(
			fn(string $status) => $mInvoicing->format($status),
			InvoicingSetting::DEAD_STATUSES
		));

		return 'pdpStatus IS NULL OR pdpStatus NOT IN ('.$deadStatuses.')';

	}

	/**
	 * Les factures qui peuvent entrer en comptabilité. Une facture masquée est arrivée sur une adresse
	 * que la structure ne synchronise pas : elle ne la reconnaît pas comme sienne. Une facture à 0 €
	 * n'a aucune écriture à produire, sauf une finale couverte par ses acomptes, dont la pièce reprend
	 * les acomptes. Une facture rejetée ou refusée n'entre pas, sauf celles que l'appelant nomme : la
	 * précomptabilité y passe celles qu'un rapprochement a réglées
	 * (\preaccounting\InvoicingLib::getReconciledDeadIds()).
	 */
	public static function whereAccountable(InvoicingModel $mInvoicing, array $invoicingIdsReconciled = []): InvoicingModel {

		if($invoicingIdsReconciled === []) {

			self::whereAlive($mInvoicing);

		} else {

			$aliveCondition = self::getAliveCondition($mInvoicing);

			$mInvoicing->or(
				fn() => $this->where($aliveCondition),
				fn() => $this->whereId('IN', $invoicingIdsReconciled),
			);

		}

		return $mInvoicing
			->whereVisible(TRUE)
			->where('priceIncludingVat != 0 OR JSON_LENGTH(deposits) > 0');

	}

	/**
	 * Resynchronise les factures incomplètes, au plus une fois toutes les SYNCHRONIZE_CRON_DELAY
	 * secondes chacune. synchronizedAt est posé à la création puis à chaque passage du connecteur de
	 * la plateforme : le même délai laisse à la PA le temps de finir de créer une facture qui vient
	 * d'être envoyée, et espace les reprises de celle qu'elle laisse incomplète.
	 *
	 * Un essai qui ne rend pas la facture, ou la rend encore sans contenu sur une facture non lue, avance
	 * ici synchronizedAt, et ici seulement : le connecteur ne l'écrit pas pour une facture non lue,
	 * pour que la visite de sa fiche ne déplace pas le calendrier de la file. Une facture non lue n'est
	 * redemandée qu'après UNREAD_RETRY_DELAY.
	 *
	 * L'abandon d'une facture non lue est signalé par le dernier essai de sa fenêtre : deux essais sont
	 * espacés d'au moins UNREAD_RETRY_DELAY, et d'au plus UNREAD_RETRY_DELAY + SYNCHRONIZE_CRON_DELAY plus
	 * l'attente de la file (cf. synchronizeByTask()), d'où la marge de deux SYNCHRONIZE_CRON_DELAY. Le
	 * signal sort donc une ou deux fois, et ne sort pas si la file a pris plus de SYNCHRONIZE_CRON_DELAY
	 * de retard sur ce dernier essai.
	 */
	public static function synchronize(\structure\Structure $eStructure): void {

		if(PlatformLib::exists() === FALSE) {
			return;
		}

		$cInvoicing = self::whereNotSynchronized(Invoicing::model())
			->select(Invoicing::getSelection())
			->or(
				fn() => $this
					->whereStatus(Invoicing::ERROR)
					->where(new \Sql('synchronizedAt <= SUBDATE(NOW(), INTERVAL '.InvoicingSetting::UNREAD_RETRY_DELAY.' SECOND)')),
				fn() => $this
					->whereStatus('!=', Invoicing::ERROR)
					->where(new \Sql('synchronizedAt <= SUBDATE(NOW(), INTERVAL '.InvoicingSetting::SYNCHRONIZE_CRON_DELAY.' SECOND)'))
			)
			->getCollection();

		if($cInvoicing->empty()) {
			return;
		}

		foreach($cInvoicing as $eInvoicing) {

			$httpCode = NULL;

			$eInvoicingSynchronized = PlatformLib::synchronizeInvoice($eStructure, $eInvoicing['partnerId'], $httpCode);

			if(
				$eInvoicingSynchronized->notEmpty() and
				$eInvoicingSynchronized->isUnread() === FALSE
			) {
				continue;
			}

			$eInvoicing['synchronizedAt'] = new \Sql('NOW()');

			self::update($eInvoicing, ['synchronizedAt']);

			if(
				$eInvoicing->isUnread() and
				\Clock::timestamp() + InvoicingSetting::UNREAD_RETRY_DELAY + 2 * InvoicingSetting::SYNCHRONIZE_CRON_DELAY >= $eInvoicing->getUnreadRetryEnd()
			) {

				// Ni le message de la PA ni rien de la facture : une erreur de la PA peut citer l'acheteur ou le vendeur
				$reason = $eInvoicingSynchronized->notEmpty() ? 'sans contenu' : 'HTTP '.($httpCode ?? 'sans réponse');

				trigger_error('SuperPDP : facture '.$eInvoicing['partnerId'].' abandonnée, détail non lu depuis '.InvoicingSetting::UNREAD_RETRY_DAYS.' jours ('.$reason.'), structure #'.$eStructure['id']);

			}

		}

	}

	public static function updateVisible(string $identifier, bool $visible): void {

		Invoicing::model()
			->or(
				fn() => $this->whereSellerElectronicAddress($identifier),
				fn() => $this->whereBuyerElectronicAddress($identifier)
			)
			->update(['visible' => $visible]);

	}
}
