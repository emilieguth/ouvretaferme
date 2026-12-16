<?php
namespace vat;

/**
 * Les factures électroniques reçues dont une déclaration de TVA déduit la taxe sur la période où le droit à déduction est
 * né, avant leur règlement, en comptabilité de trésorerie d'une structure assujettie, livre des recettes compris.
 *
 * Pour tout redevable, la taxe d'une livraison de biens est exigible à la livraison (article 269 du CGI, 2-a), le droit à
 * déduction naît à cette date (article 271 du CGI, I-2) et la déduction s'opère au titre du mois de cette naissance
 * (article 271 du CGI, I-3), dès que la facture est détenue à la date du dépôt de la déclaration de la période
 * (BOI-TVA-DED-40-20, § 25). À compter du 2027-01-01, ces articles sont repris par le CIBS : le droit naît quand la
 * taxe devient exigible (article L222-2 du CIBS) et se déduit quand la facture est détenue (article L224-2 du CIBS). La
 * recodification est faite à droit constant et le § 25 reste opposable (ordonnance n° 2025-1247, JORFTEXT000053091516,
 * article 46, III ; BOI-RES-TVA-000253, 2.1 et 3.1) : la règle de période ne change pas en 2027. Elle tient au § 25 et
 * se relit s'il est rapporté ou réécrit. Une prestation de services reste déduite à son règlement : sa taxe est exigible à
 * l'encaissement (article 269 du CGI, 2-c), sauf option du prestataire pour les débits.
 *
 * Le périmètre est toute la trésorerie assujettie (décidé le 2026-11-23). La tolérance du BOI-TVA-SECT-80-30-50-10, § 90,
 * qui retarde la prise en charge de la taxe des biens livrés et non payés, ne vaut que pour le régime simplifié des
 * bénéfices agricoles (article 69 du CGI, II) : hors de ce régime, aucun texte ne la porte.
 *
 * Une trace par facture et par déclaration fige ce que la déclaration a pris : une facture tracée n'entre dans aucune
 * autre déclaration, et son règlement ne déduit plus la part déjà prise.
 */
class DeclarationPurchaseLib extends DeclarationPurchaseCrud {

	// Les catégories de TVA d'une ligne qui ne relèvent pas de cette déduction : l'autoliquidation et l'acquisition
	// intracommunautaire déclarent leur taxe due et déductible à part (BR-FR-15)
	const array VAT_CATEGORIES_EXCLUDED = ['AE', 'K'];

	// La clé de la photo de la comptabilité (Declaration collectedData) qui porte les factures que l'enregistrement a
	// comptées (getCollectedTaken()). Elle n'est pas une case : les lecteurs des cases de la photo la sautent, une case
	// absente de la comptabilité du jour ne se comparant pas (CerfaLib::getChangedFields())
	const string COLLECTED_KEY = 'declarationPurchase';

	/**
	 * Le premier jour d'un droit qu'une déclaration rattrape d'elle-même. Une facture dont le droit est né avant, que la
	 * déclaration de sa période n'a pas prise, n'est ni omise ni perdue : elle reste à son règlement, comme avant la
	 * déduction sur la période du droit, et se rend à part, sous `rightFrom` (getCandidates()). POSTPONED_RIGHT_FROM est
	 * la raison de ce report. Le choix de l'utilisateur l'emporte : laissée à la période, elle est rattrapée dans le
	 * délai de l'article 208, I de l'annexe II au CGI, ou perdue au-delà (getCandidates()). Ce délai court jusqu'au
	 * 31 décembre de la deuxième année qui suit la naissance du droit : sans choix de l'utilisateur, aucune facture ne peut
	 * donc être perdue avant le 01/01/2029.
	 */
	const string RIGHT_FROM = '2026-01-01';

	// La raison d'une facture reportée au règlement parce que son droit est né avant RIGHT_FROM, celle que getCandidates()
	// rend sous `rightFrom`
	const string POSTPONED_RIGHT_FROM = 'rightFrom';

	// L'origine d'une facture que la règle laisse au règlement parce que son fournisseur est à la TVA sur les
	// encaissements (getRightByRule()). Elle ne se trace jamais, une trace ne naissant que d'une part datée : elle n'est
	// donc pas une valeur de `rightOrigin`
	const string SUPPLIER_ON_PAYMENT = 'supplierOnPayment';

	// La raison d'une facture ou d'un avoir que la déclaration prendrait, mais que la photo d'un autre brouillon compte
	// (getDrafted()), celle que getCandidates() rend sous `drafted`
	const string COUNTED_BY_DRAFT = 'countedByDraft';

	// La raison d'une facture dont le droit est né dans la période et qu'une déclaration déposée d'une période suivante a
	// rattrapée (getCaughtUpLater())
	const string COUNTED_BY_DEPOSIT = 'countedByDeposit';

	// La raison d'un avoir dont la limite écarte une part de la taxe, celle que getCreditNoteCandidate() rend sous
	// `vatBeyondDeduction`
	const string CREDIT_NOTE_LIMITED = 'creditNoteLimited';

	/**
	 * Le délai de l'article 208, I de l'annexe II au CGI n'est pas contrôlé sur un règlement : l'écart au texte est dit sur
	 * isOmitted(). Le délai se juge à la date du dépôt de la déclaration qui prend la taxe. Hypothèse : la première taxe
	 * qu'il pourrait atteindre est celle d'une facture dont le droit est né en 2025, laissée à son règlement (RIGHT_FROM),
	 * prise par une déclaration déposée à partir du 01/01/2028. Un droit né en 2024 l'atteindrait dès une déclaration
	 * déposée à partir du 01/01/2027.
	 *
	 * Mesuré en dev le 23/11/2026 par php framework/lime.php -e dev -r, comptes seuls, chaque base ouverte sans migration :
	 * sur les 17 bases présentes des structures qui ont la plateforme agréée, 44 factures reçues synchronisées avec TVA,
	 * 5 encore dues, aucune au droit né avant le 01/01/2026 ni avant le 01/01/2025, la date du droit lue par getRight(),
	 * date de livraison comprise, et non par la date de la facture. Production non vérifiée : une facture encore due au
	 * droit né avant le 01/01/2025 rouvre le point avant les premiers dépôts de janvier 2027, sa taxe étant alors déduite
	 * hors délai à son règlement sans que la raison POSTPONED_RIGHT_FROM le dise.
	 *
	 * Le contrôle s'écrit avant le 01/01/2028 et agit au calcul de la déclaration. Le test
	 * DeclarationPurchaseTest::testDeadlineUncheckedUntil() l'annonce DEADLINE_NOTICE_IN_MONTHS mois plus tôt
	 * (isDeadlineCheckDue()).
	 */
	const string DEADLINE_UNCHECKED_UNTIL = '2028-01-01';

	// Combien de mois avant DEADLINE_UNCHECKED_UNTIL le test prévient
	const int DEADLINE_NOTICE_IN_MONTHS = 6;

	/**
	 * Les dates du droit à déduction de chaque ligne d'une facture reçue, et la règle qui les a fixées. Une date NULL laisse
	 * la ligne à son règlement. Le choix de l'utilisateur, quand il veut la période, garde les dates de la règle et ne fait
	 * que donner leur date d'émission aux lignes que la règle laissait au règlement.
	 *
	 * L'ordre est celui du plan, chaque donnée de la facture l'emportant sur la suivante :
	 *  1. la date d'exigibilité (BT-7), que le vendeur ne porte qu'avec une date connue ;
	 *  2. le code de la date d'exigibilité (BT-8, BR-CL-06) : au paiement (432, 72) ; à la livraison (35, 29), la date de
	 *     livraison (BT-72), à défaut la date d'émission (BT-2), la livraison n'étant due sur la facture que si elle
	 *     diffère de l'émission (article 242 nonies A de l'annexe II au CGI, I, 10°) ; à l'émission (3, 5), qui dit
	 *     l'option du prestataire pour les débits : une prestation prend la date d'émission, un bien reste à sa
	 *     livraison (article 269 du CGI, 2-a et 2-c) ;
	 *  3. le cadre de facturation (BT-23, BR-FR-08) : un bien (B) à sa livraison, sauf d'un fournisseur à la TVA sur les
	 *     encaissements, au paiement ; une prestation (S) au paiement ; une facture déjà payée (chiffre 2) ne laisse rien ;
	 *  4. une facture double (M) ou sans cadre, au paiement.
	 *
	 * `$withSupplier` à FALSE lit la règle sans la marque du fournisseur : une facture tracée garde ce que sa déclaration a
	 * pris, et une marque posée après la trace ne change pas ce que ses règlements soldent (getDeducted()).
	 *
	 * Le choix de la période (« sur cette période ») ne lit pas la marque : la facture de biens d'un fournisseur marqué
	 * prend sa livraison, comme sans la marque. La date tracée est donc celle que getDeducted() et getCovered() refont
	 * sans la marque, et un règlement solde exactement ce que la trace a pris.
	 *
	 * @return array{origin: string, dates: array<int, ?string>}
	 */
	public static function getRight(\invoicing\Invoicing $eInvoicing, bool $withSupplier = TRUE): array {

		$eInvoicing->expects(['date', 'vatDueDate', 'vatDueDateCode', 'vatDeductionChoice', 'raw', 'cLine', 'seller']);

		$isPeriod = ($eInvoicing['vatDeductionChoice'] === \invoicing\Invoicing::PERIOD);

		// Sous le choix de la période, la marque n'est pas lue : la date ne dépend que de la facture
		$right = self::getRightByRule($eInvoicing, ($withSupplier and $isPeriod === FALSE));

		if($isPeriod) {

			$right['origin'] = DeclarationPurchase::USER;
			$right['dates'] = array_map(fn(?string $date) => $date ?? $eInvoicing['date'], $right['dates']);

		}

		return $right;

	}

	/**
	 * La règle de getRight(), sans le choix de l'utilisateur.
	 *
	 * Sans code d'exigibilité qui la date, une facture double (M) ou sans cadre ne dit pas ce qui est un bien : la nature
	 * de ses lignes vaut toujours un bien quand la ligne porte une unité (lecture de la facture par le connecteur de la plateforme), ce qui ferait déduire
	 * une prestation à sa livraison. Elle est laissée au paiement, et l'utilisateur peut choisir la période. Sous un code
	 * à l'émission (3, 5), la nature de la ligne départage encore le bien de la prestation.
	 *
	 * Le fournisseur à la TVA sur les encaissements (`thirdParty\ThirdParty.hasSupplierVatOnPayment`) : la taxe de ses
	 * livraisons de biens est exigible à l'encaissement, sauf option pour les débits, chez l'exploitant agricole au
	 * régime simplifié agricole (article 298 bis du CGI, I, 2° ; BOI-TVA-SECT-80-30-30 § 10) comme chez le négociant en
	 * bestiaux (article 298 bis du CGI, II, 4°). Rien sur sa facture ne le dit quand elle n'en porte pas la mention : la
	 * marque, posée par l'utilisateur sur le tiers, laisse au paiement sa facture de biens (B) encore à payer, que la règle
	 * lirait sinon à la livraison. Elle vient après la date et le code d'exigibilité : une facture qui dit l'option pour
	 * les débits (3, 5 ; article 77 de l'annexe III au CGI, 1) ou sa livraison (35, 29) l'emporte, et la marque ne change
	 * rien à une facture que la règle laisse déjà au paiement. Le choix de l'utilisateur sur la facture garde le dernier
	 * mot (getRight()), et sous le choix de la période la marque n'est pas lue. Sans la marque, la règle lit ce fournisseur comme un fournisseur au régime général, ce que
	 * l'onglet Factures d'achat dit (`DeclarationPurchaseUi::getRuleSupplier()`).
	 *
	 * Une limite que la facture ne montre pas : un exploitant dont l'activité commerciale accessoire sort du régime agricole
	 * (article 298 bis du CGI, III bis) facture ces ventes au régime général.
	 */
	private static function getRightByRule(\invoicing\Invoicing $eInvoicing, bool $withSupplier = TRUE): array {

		$cLine = self::getTaxedLines($eInvoicing);

		$deliveryDate = self::getDeliveryDate($eInvoicing);
		$goodsDate = $deliveryDate ?? $eInvoicing['date'];

		if($eInvoicing['vatDueDate'] !== NULL) {
			return self::getRightForAll(DeclarationPurchase::VAT_DUE_DATE, $cLine, $eInvoicing['vatDueDate']);
		}

		$code = $eInvoicing['vatDueDateCode'];

		if(in_array($code, \invoicing\InvoicingSetting::VAT_DUE_DATE_CODES_PAYMENT, TRUE)) {
			return self::getRightForAll(DeclarationPurchase::VAT_DUE_DATE_CODE, $cLine, NULL);
		}

		if(in_array($code, [\invoicing\InvoicingSetting::VAT_DUE_DATE_UBL_DELIVERY, \invoicing\InvoicingSetting::VAT_DUE_DATE_CII_DELIVERY], TRUE)) {
			return self::getRightForAll(DeclarationPurchase::VAT_DUE_DATE_CODE, $cLine, $goodsDate);
		}

		$businessProcess = self::getBusinessProcess($eInvoicing);

		if(in_array($code, [\invoicing\InvoicingSetting::VAT_DUE_DATE_UBL_INVOICE_ISSUE, \invoicing\InvoicingSetting::VAT_DUE_DATE_CII_INVOICE_ISSUE], TRUE)) {

			$dates = [];

			foreach($cLine as $eLine) {
				$dates[$eLine['id']] = self::isGood($eLine, $businessProcess) ? $goodsDate : $eInvoicing['date'];
			}

			return ['origin' => DeclarationPurchase::VAT_DUE_DATE_CODE, 'dates' => $dates];

		}

		// Un code hors de la liste ne passe pas une plateforme qui valide (BR-CL-06) : le cadre de facturation décide
		if($businessProcess !== NULL) {

			// Une facture déposée déjà payée n'a plus rien à régler
			if(mb_substr($businessProcess, 1, 1) === '2') {
				return self::getRightForAll(DeclarationPurchase::BUSINESS_PROCESS, $cLine, NULL);
			}

			if(mb_substr($businessProcess, 0, 1) === 'B') {

				if($withSupplier and $eInvoicing['seller']->notEmpty() and $eInvoicing['seller']['hasSupplierVatOnPayment']) {
					return self::getRightForAll(self::SUPPLIER_ON_PAYMENT, $cLine, NULL);
				}

				return self::getRightForAll(DeclarationPurchase::BUSINESS_PROCESS, $cLine, $goodsDate);

			}

			// Une facture double (M) est laissée au paiement comme une facture sans cadre
			return self::getRightForAll(DeclarationPurchase::BUSINESS_PROCESS, $cLine, NULL);

		}

		return self::getRightForAll(DeclarationPurchase::LINE_NATURE, $cLine, NULL);

	}

	/**
	 * Une facture que la règle laisse au paiement parce que son cadre ne dit ni un bien ni une prestation : double (M) ou
	 * sans cadre, sans date ni code d'exigibilité (getRightByRule()).
	 */
	private static function isPostponedByFrame(\invoicing\Invoicing $eInvoicing): bool {

		if($eInvoicing['vatDueDate'] !== NULL or in_array($eInvoicing['vatDueDateCode'], [
			...\invoicing\InvoicingSetting::VAT_DUE_DATE_CODES_PAYMENT,
			\invoicing\InvoicingSetting::VAT_DUE_DATE_UBL_DELIVERY, \invoicing\InvoicingSetting::VAT_DUE_DATE_CII_DELIVERY,
			\invoicing\InvoicingSetting::VAT_DUE_DATE_UBL_INVOICE_ISSUE, \invoicing\InvoicingSetting::VAT_DUE_DATE_CII_INVOICE_ISSUE,
		], TRUE)) {
			return FALSE;
		}

		$businessProcess = self::getBusinessProcess($eInvoicing);

		return (
			$businessProcess === NULL or
			(mb_substr($businessProcess, 0, 1) === 'M' and mb_substr($businessProcess, 1, 1) !== '2')
		);

	}

	/** Une facture que la règle laisse au paiement parce que son fournisseur est à la TVA sur les encaissements. */
	private static function isPostponedBySupplier(\invoicing\Invoicing $eInvoicing): bool {
		return (self::getRightByRule($eInvoicing)['origin'] === self::SUPPLIER_ON_PAYMENT);
	}

	/**
	 * Une facture depuis laquelle l'onglet Factures d'achat propose de marquer son fournisseur à la TVA sur les encaissements : une
	 * facture de biens (B) d'un tiers pas encore marqué. Un acompte ne dit rien du fournisseur, sa taxe étant exigible à
	 * l'encaissement chez tout vendeur de biens (article 269 du CGI, 2-a), et un avoir suit la facture qu'il cite. Une
	 * facture qui dit sa taxe exigible à l'émission, par l'option pour les débits, ou à la livraison (3, 5, 35, 29) dit
	 * que son fournisseur n'est pas, pour elle, à la TVA sur les encaissements. Une date de TVA portée par la facture
	 * (BT-7) laisse l'entrée : elle fixe la date de cette facture et ne dit rien du régime du fournisseur, et la marque vaut
	 * pour ses factures suivantes, même si celle-ci garde sa propre date.
	 */
	private static function isSupplierMarkable(\invoicing\Invoicing $eInvoicing): bool {

		return (
			$eInvoicing['seller']->notEmpty() and
			$eInvoicing['seller']->acceptMarkSupplierVatOnPayment() and
			$eInvoicing['profile'] !== \invoicing\Invoicing::DEPOSIT and
			\invoicing\InvoicingLib::isDepositType($eInvoicing['type']) === FALSE and
			$eInvoicing->isIncomingFlow() === FALSE and
			mb_substr(self::getBusinessProcess($eInvoicing) ?? '', 0, 1) === 'B' and
			in_array($eInvoicing['vatDueDateCode'], \invoicing\InvoicingSetting::VAT_DUE_DATE_CODES_DEBIT, TRUE) === FALSE
		);

	}

	/**
	 * Une facture reçue qui dit son fournisseur à la TVA sur les encaissements : une facture de biens (cadre B1) dont le code
	 * d'exigibilité (BT-8) dit la taxe exigible au paiement (432, 72). Sa réception marque le fournisseur
	 * (la synchronisation de la plateforme, `\invoicing\PlatformLib::synchronize()`).
	 *
	 * C'est un signal et non une preuve : une facture B1 émise et payée avant la livraison rend aussi la taxe exigible à
	 * l'encaissement chez un vendeur au régime général (article 269 du CGI, 2-a), sans être typée acompte. Le fournisseur
	 * marqué reste donc dans la liste de l'onglet Factures d'achat, où l'utilisateur retire la marque, et une
	 * resynchronisation de la même facture ne la repose pas.
	 *
	 * Le cadre se borne à B1 : une facture déjà payée (B2), définitive après acompte (B4), d'e-reporting (B7) ou
	 * multi-vendeurs (B8) ne dit rien du régime du fournisseur, même avec un code au paiement. Un acompte non plus, sa taxe
	 * étant exigible à l'encaissement chez tout vendeur de biens (article 269 du CGI, 2-a). Un avoir suit la facture qu'il
	 * cite : isIncomingFlow() l'écarte, en 381 comme en 380 aux totaux négatifs. Une autofacture porte le code de son
	 * acheteur, pas celui du fournisseur.
	 */
	public static function isSupplierVatOnPaymentStated(\invoicing\Invoicing $eInvoicing): bool {

		return (
			$eInvoicing->isBuyer() and
			$eInvoicing->isSelfBilled() === FALSE and
			$eInvoicing->isIncomingFlow() === FALSE and
			$eInvoicing['profile'] !== \invoicing\Invoicing::DEPOSIT and
			\invoicing\InvoicingLib::isDepositType($eInvoicing['type']) === FALSE and
			self::getBusinessProcess($eInvoicing) === 'B1' and
			in_array($eInvoicing['vatDueDateCode'], \invoicing\InvoicingSetting::VAT_DUE_DATE_CODES_PAYMENT, TRUE)
		);

	}

	private static function getRightForAll(string $origin, \Collection $cLine, ?string $date): array {

		return [
			'origin' => $origin,
			'dates' => array_fill_keys($cLine->getIds(), $date),
		];

	}

	/**
	 * Un bien ou une prestation : la lettre du cadre de facturation (BR-FR-08) pour une facture de biens (B) ou de
	 * prestations (S), la nature de la ligne pour une facture double (M) ou sans cadre.
	 */
	private static function isGood(\invoicing\Line $eLine, ?string $businessProcess): bool {

		return match(mb_substr($businessProcess ?? '', 0, 1)) {
			'B' => TRUE,
			'S' => FALSE,
			default => ($eLine['nature'] === \invoicing\Line::GOOD),
		};

	}

	/** La date de livraison (BT-72), que la plateforme ne range dans aucune colonne. */
	public static function getDeliveryDate(\invoicing\Invoicing $eInvoicing): ?string {

		return $eInvoicing['raw']['delivery_information']['delivery_date'] ?? NULL;

	}

	/** Le cadre de facturation (BT-23), que la plateforme ne range dans aucune colonne. */
	public static function getBusinessProcess(\invoicing\Invoicing $eInvoicing): ?string {

		return $eInvoicing['raw']['process_control']['business_process_type'] ?? NULL;

	}

	/** Les lignes qui portent une taxe que cette déduction concerne. */
	private static function getTaxedLines(\invoicing\Invoicing $eInvoicing): \Collection {

		return $eInvoicing['cLine']->find(fn(\invoicing\Line $eLine) => (
			$eLine->isAccountable() and
			in_array($eLine['vatCode'], self::VAT_CATEGORIES_EXCLUDED, TRUE) === FALSE
		));

	}

	/**
	 * La part de la facture que prend une période qui finit le `$to` : la taxe de chaque taux de la ventilation (BG-23),
	 * au prorata de la base des lignes dont le droit est né au plus tard ce jour, puis au prorata de ce qui reste dû à
	 * cette date (`$ratio`). La part des lignes passées à un compte d'immobilisation va au 44562, case 0703, à la même
	 * date que tout bien livré : le BOI-TVA-SECT-80-30-40 nomme les immobilisations, mais ne porte aucune règle sur la date
	 * de déduction de leur taxe.
	 *
	 * Le total de la taxe prise est pris sur la taxe de chaque taux de la ventilation (BG-23), au prorata des bases, et
	 * non sur une somme de lignes arrondies. Il est arrondi au centime, puis coupé entre les biens et les immobilisations
	 * (splitVat()) : les deux parts font la taxe de la pièce, au centime.
	 *
	 * Une facture finale qui reprend des acomptes liés (`deposits`) ne prend que la taxe de son net : la taxe des acomptes,
	 * portée par leur propre facture, est retirée de chaque taux au prorata de son montant TTC (getDepositVat()).
	 *
	 * Une finale dont les acomptes ont porté plus de taxe qu'elle a une taxe nette négative, une déduction négative tracée
	 * à la date du droit de ses lignes, comme la taxe d'une facture ordinaire. C'est un choix du produit, pas une règle de
	 * droit : aucun texte ne nomme ce cas. Le plus proche est le CGI, article 271, II, 3, qui fait rectifier la déduction
	 * au mois où l'acheteur a connaissance de la rectification.
	 *
	 * Les montants sont signés comme le flux du document : négatifs pour un avoir.
	 *
	 * @param array<int, ?string> $dates La date du droit de chaque ligne taxée, NULL quand il n'est pas né (getRight())
	 * @return array{rightDate: ?string, amountExcludingVat: float, vat: float, vatAsset: float}
	 */
	public static function getTaken(\invoicing\Invoicing $eInvoicing, array $dates, string $to, float $ratio): array {

		$eInvoicing->expects(['vatByRate', 'cLine', 'priceIncludingVat', 'paymentAmount']);

		$cLine = self::getTaxedLines($eInvoicing);

		$depositVat = self::getDepositVat($eInvoicing);
		$depositBase = max((float)$eInvoicing['priceIncludingVat'], (float)$eInvoicing['paymentAmount']);

		$rightDate = NULL;

		foreach($cLine as $eLine) {

			$date = $dates[$eLine['id']];

			if($date !== NULL and $date <= $to and ($rightDate === NULL or $date > $rightDate)) {
				$rightDate = $date;
			}

		}

		$amount = 0.0;
		$vat = 0.0;
		$vatAsset = 0.0;

		// Une facture reçue sans ventilation de TVA (BG-23) laisse vatByRate à NULL : elle ne prend alors rien
		foreach(($eInvoicing['vatByRate'] ?? []) as $byRate) {

			// Une ventilation déjà enregistrée sans la clé de sa catégorie (BT-118) se lit comme une catégorie absente
			$vatCategoryCode = $byRate['vatCategoryCode'] ?? NULL;

			if(in_array($vatCategoryCode, self::VAT_CATEGORIES_EXCLUDED, TRUE)) {
				continue;
			}

			$baseAll = 0.0;
			$baseTaken = 0.0;
			$baseAsset = 0.0;

			foreach($cLine as $eLine) {

				if(
					round((float)$eLine['vatRate'], 2) !== round((float)$byRate['vatRate'], 2) or
					($eLine['vatCode'] !== NULL and $vatCategoryCode !== NULL and $eLine['vatCode'] !== $vatCategoryCode)
				) {
					continue;
				}

				$base = (float)$eLine['netPriceExcludingVat'];
				$baseAll += $base;

				$date = $dates[$eLine['id']];

				if($date === NULL or $date > $to) {
					continue;
				}

				$baseTaken += $base;

				if(\asset\AssetLib::isAsset((string)$eLine['accountNumber'])) {
					$baseAsset += $base;
				}

			}

			if($baseAll === 0.0) {
				continue;
			}

			$vatRate = (float)$byRate['vat'];

			if($depositVat !== 0.0 and $depositBase > 0.0) {
				$vatRate -= $depositVat * ((float)$byRate['amount'] + (float)$byRate['vat']) / $depositBase;
			}

			$amount += (float)$byRate['amount'] * $baseTaken / $baseAll;
			$vat += $vatRate * ($baseTaken - $baseAsset) / $baseAll;
			$vatAsset += $vatRate * $baseAsset / $baseAll;

		}

		$sign = self::isReversed($eInvoicing) ? -1 : 1;

		// `$sign` porte le sens du flux, qu'un avoir renverse, et `$direction` le signe de la taxe nette rapporté à celui de
		// la base. Un avoir aux montants négatifs a une taxe et une base négatives, dont le rapport est positif : seul son
		// flux le renverse. Une finale dont les acomptes ont porté plus de taxe qu'elle a une base positive et une taxe nette
		// négative, que la trace garde. La taxe d'un taux, nette des acomptes, peut aussi être de signe contraire à celle de
		// la pièce : les deux parts sont coupées sur leur somme, chacune gardant son signe relatif à elle
		$direction = (($vat + $vatAsset) * $amount < 0.0) ? -1 : 1;

		[$vatCents, $vatAssetCents] = self::splitVat((int)round(abs($vat + $vatAsset) * $ratio * 100), $direction * $vat, $direction * $vatAsset);

		return [
			'rightDate' => $rightDate,
			'amountExcludingVat' => round($sign * abs($amount) * $ratio, 2),
			'vat' => round($sign * $direction * $vatCents / 100, 2),
			'vatAsset' => round($sign * $direction * $vatAssetCents / 100, 2),
		];

	}

	/**
	 * Le montant auquel répond la taxe que prend la facture (getTaken()) : son net, moins l'acompte qu'elle dit déjà réglé
	 * (BT-113) quand cet acompte est une facture liée dont la taxe est retirée (getDepositVat()).
	 */
	private static function getDueTotal(\invoicing\Invoicing $eInvoicing): float {

		$eInvoicing->expects(['netPriceIncludingVat', 'paymentDepositAmount', 'amountDueForPayment', 'priceIncludingVat']);

		$total = (float)$eInvoicing['netPriceIncludingVat'];

		if(self::hasLinkedDeposits($eInvoicing) and $eInvoicing->isPrepaid() === FALSE) {
			$total -= (float)$eInvoicing['paymentDepositAmount'];
		}

		return round($total, 2);

	}

	/**
	 * Le net de la facture moins ce que Ouvretaferme y a rapproché, ou moins ce qu'une facture arrivée réglée déclare
	 * réglé (BT-113). L'acompte d'une facture qui n'est pas soldée, que `\invoicing\Invoicing::getRemainingAmount()`
	 * compte comme réglé, se retire ici à part : sa taxe a été exigible à son encaissement.
	 */
	private static function getUnpaid(\invoicing\Invoicing $eInvoicing): float {

		$eInvoicing->expects(['netPriceIncludingVat', 'paymentAmount']);

		$paid = $eInvoicing->isPrepaid() ? $eInvoicing->getPrepaidAmount() : (float)$eInvoicing['paymentAmount'];

		return round((float)$eInvoicing['netPriceIncludingVat'] - $paid, 2);

	}

	/** Une facture finale qui reprend des factures d'acompte (`deposits`), comme l'export la lit (\preaccounting\FecPaymentLib). */
	private static function hasLinkedDeposits(\invoicing\Invoicing $eInvoicing): bool {

		$eInvoicing->expects(['profile', 'deposits']);

		return ($eInvoicing['profile'] === \invoicing\Invoicing::FINAL and $eInvoicing['deposits'] !== []);

	}

	/**
	 * La taxe des acomptes liés à une facture finale (`deposits`), que l'export reprend de leur propre facture quand il écrit
	 * un règlement de la finale (\preaccounting\FecLib::generateInvoicingDepositTakeover()) et retire de la taxe de chaque
	 * taux au prorata de son montant TTC (\preaccounting\RatioTransactionLib::splitByVat()). Rien pour une autre facture.
	 * Une ligne à 0 % reçoit aussi sa part de cette taxe, que l'export n'écrit pas : les autres taux en retirent d'autant
	 * moins, et les règlements font déduire plus que la taxe du net.
	 */
	private static function getDepositVat(\invoicing\Invoicing $eInvoicing): float {

		if(self::hasLinkedDeposits($eInvoicing) === FALSE) {
			return 0.0;
		}

		$vats = \invoicing\Invoicing::model()
			->select('vat')
			->whereId('IN', $eInvoicing['deposits'])
			->getColumn('vat');

		return round(array_sum(array_map(fn($vat) => (float)$vat, $vats)), 2);

	}

	/**
	 * Coupe `$totalCents` entre la taxe des biens et celle des immobilisations, au prorata de `$vatWeight` et de
	 * `$vatAssetWeight` : la part des biens est arrondie au centime le plus proche, la demi-unité vers le haut, et la part
	 * des immobilisations prend le reste. Les deux parts font ensemble le total au centime, quand deux arrondis séparés
	 * feraient monter deux demi-centimes. Le prorata est arrondi à six décimales avant le centime, pour qu'une demi-unité
	 * calculée en virgule flottante se lise comme une demi-unité.
	 *
	 * Un poids peut être négatif, quand la taxe d'un taux nette des acomptes est de signe contraire à celle de la pièce :
	 * sa part l'est aussi, et la demi-unité l'arrondit vers zéro (-0,5 centime donne 0), l'autre part prenant le centime.
	 * Des poids dont la somme est nulle au centime (0 et 0, ou -x et +x, à l'erreur de la virgule flottante près) n'ont
	 * plus rien à couper : les deux parts sont nulles. Une trace restée à -x / +x, nette de 0, rend donc 0 / 0 à un
	 * règlement partiel, quand chaque compte en doit encore sa part : le 44566 et le 44562, les cases 0702 et 0703, sont
	 * décalés de -x et +x au prorata réglé jusqu'au dernier règlement, qui prend la trace entière et résorbe le décalage.
	 * Le 44585 est juste à chaque règlement.
	 *
	 * @return array{0: int, 1: int} Les deux parts en centimes, chacune du signe de son poids rapporté à la somme des poids
	 */
	private static function splitVat(int $totalCents, float $vatWeight, float $vatAssetWeight): array {

		if($totalCents === 0 or round($vatWeight + $vatAssetWeight, 2) === 0.0) {
			return [0, 0];
		}

		$vatCents = (int)floor(round($totalCents * $vatWeight / ($vatWeight + $vatAssetWeight), 6) + 0.5);

		return [$vatCents, $totalCents - $vatCents];

	}

	/** Un avoir, ou une facture aux totaux négatifs, rend ce que la facture réclamait (Invoicing::isIncomingFlow()). */
	private static function isReversed(\invoicing\Invoicing $eInvoicing): bool {

		return $eInvoicing->isIncomingFlow();

	}

	/**
	 * La part de la facture encore due à la fin de la période : ce qui reste dû aujourd'hui, augmenté de ce qui a été réglé
	 * depuis. La part réglée par un acompte (BT-113) d'une facture qui n'est pas soldée a vu sa taxe exigible à
	 * l'encaissement de l'acompte (article 269 du CGI, 2-a) : elle n'est pas prise. Quand cet acompte est aussi une facture
	 * liée, dont getTaken() a déjà retiré la taxe, le ratio est pris sur ce que la finale laisse à régler (getDueTotal()),
	 * pour que la part de l'acompte ne soit pas retirée deux fois.
	 *
	 * La trace de ce qui reste dû est la taxe au prorata, et non la taxe moins ce que l'export fait porter aux règlements
	 * de la période, chacun arrondi au centime : deux règlements de la période peuvent laisser un centime d'écart, que le
	 * dernier règlement rend quand il solde la facture.
	 *
	 * @param float $paidAfter Ce que soldent les règlements datés après la fin de la période, moins l'écart que l'export a
	 * soldé (getPaidAfter(), getGapSettled())
	 */
	public static function getRemainingRatio(\invoicing\Invoicing $eInvoicing, float $paidAfter): float {

		$eInvoicing->expects(['netPriceIncludingVat', 'paymentDepositAmount', 'amountDueForPayment', 'priceIncludingVat', 'paymentAmount']);

		$total = self::getDueTotal($eInvoicing);

		if(round($total, 2) === 0.0) {
			return 0.0;
		}

		$deposit = $eInvoicing->isPrepaid() ? 0.0 : (float)$eInvoicing['paymentDepositAmount'];

		$remaining = round(self::getUnpaid($eInvoicing) - $deposit + $paidAfter, 2);

		return max(0.0, min(1.0, $remaining / $total));

	}

	/**
	 * L'écart que l'export a soldé sur le règlement d'une facture (\payment\Payment::getAccountingGap()) : un règlement
	 * seul, rapproché d'un mouvement de son montant, à qui il manque moins que le seuil de la structure pour solder la
	 * facture. L'export fait porter à ce règlement tout le prix et toute la taxe (`settleRemainder` de
	 * \preaccounting\RatioTransactionLib) : la facture est soldée à sa date, et le règlement solde son montant augmenté
	 * de l'écart. Le compte suit l'export, sans quoi la taxe de l'écart serait déduite par le règlement et encore par la
	 * trace. Un règlement sans mouvement, un écart porté par le mouvement, un trop-perçu, un règlement partiel au-delà du
	 * seuil ou une facture à plusieurs règlements ne soldent pas d'écart. Une facture finale qui reprend un acompte solde
	 * le sien comme les autres, et l'export fait porter au règlement toute la taxe de son net.
	 *
	 * Un règlement exporté se lit dans son écriture (`accountingHash`), et non dans le seuil du jour : l'écart soldé est
	 * la ligne que l'export y a écrite pour lui (\preaccounting\FecLib::generateGapLines()), au compte de l'écart
	 * (\account\AccountLib::getGapAccountNumber(), 658, 758 ou 471) et du côté du mouvement bancaire, celui d'une somme
	 * qui manque ; un trop-perçu s'écrit de l'autre côté. Le 471 n'est lu que pour les règlements exportés avant le
	 * 21/09/2026 (a8e5ff2470) : jusque-là, hors livre des recettes, l'export soldait au 471 une somme qui manquait au-delà
	 * du seuil ; depuis, un tel règlement est partiel et n'a pas d'écart (\payment\Payment::getAccountingGap()), et le
	 * 471 ne reçoit plus que le trop-perçu, de l'autre côté. Les lignes de taxe ne le disent pas toujours : sur une finale
	 * à acomptes liés réglée en plusieurs fois, l'export fait porter à un règlement partiel une taxe qui ne retire pas
	 * celle des acomptes, et elle peut valoir celle de toute la pièce. Un seuil changé après l'export, ou un second
	 * règlement après un écart soldé, ne change donc plus ce que l'écriture a fait, et un écart que l'export n'a pas
	 * soldé, au-delà du seuil du moment, ne l'est pas davantage quand le seuil est relevé ensuite.
	 *
	 * Ce que la lecture laisse ouvert :
	 *  - un règlement pas encore exporté, ou dont l'écriture n'est plus en base, garde le calcul du jour, celui que
	 *    l'export ferait aujourd'hui (getGapSettledToday()) : le seuil et le nombre de règlements du moment. L'export qui
	 *    suivra peut encore trancher autrement si le seuil change entre-temps ;
	 *  - une écriture retouchée à la main est lue telle qu'elle est, sans que rien le signale : une ligne d'écart retirée
	 *    laisse l'écart non soldé, et la trace reprend la taxe de ce qui manque (testGapSettledEntryEditedByHand()).
	 *
	 * @param \Collection<\invoicing\Invoicing> $cInvoicing
	 * @return array<int, array<int, float>> Par facture, l'écart soldé sous l'identifiant de son règlement
	 */
	private static function getGapSettled(\structure\Structure $eStructure, \Collection $cInvoicing): array {

		if($cInvoicing->empty()) {
			return [];
		}

		$cPayment = \payment\Payment::model()
			->select(\preaccounting\PaymentLib::getSelectionForDocument())
			->whereStructure($eStructure)
			->whereStatus(\payment\Payment::PAID)
			->whereInvoicing('IN', $cInvoicing->getIds())
			->getCollection();

		$hashes = array_values(array_filter($cPayment->getColumn('accountingHash')));

		$isGap = '(accountLabel LIKE '.\journal\Operation::model()->format(\account\AccountSetting::CHARGES_OTHER_CLASS.'%').' OR accountLabel LIKE '.\journal\Operation::model()->format(\account\AccountSetting::PRODUCT_OTHER_CLASS.'%').' OR accountLabel LIKE '.\journal\Operation::model()->format(\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS.'%').')';

		$cOperation = ($hashes === []) ? new \Collection() : \journal\Operation::model()
			->select([
				'hash',
				'gapDebit' => new \Sql('SUM(IF('.$isGap.' AND type = '.\journal\Operation::model()->format(\journal\Operation::DEBIT).', amount, 0))', 'float'),
				'gapCredit' => new \Sql('SUM(IF('.$isGap.' AND type = '.\journal\Operation::model()->format(\journal\Operation::CREDIT).', amount, 0))', 'float'),
			])
			->whereHash('IN', $hashes)
			->group('hash')
			->getCollection(index: 'hash');

		$cPaymentByInvoicing = [];

		foreach($cPayment as $ePayment) {
			$cPaymentByInvoicing[$ePayment['invoicing']['id']][] = $ePayment;
		}

		$gaps = [];

		foreach($cInvoicing as $eInvoicing) {

			foreach($cPaymentByInvoicing[$eInvoicing['id']] ?? [] as $ePayment) {

				// Sans écriture en base, le calcul du jour, qui ne solde un écart que sur un règlement unique
				if($ePayment['accountingHash'] === NULL or $cOperation->offsetExists($ePayment['accountingHash']) === FALSE) {

					if(count($cPaymentByInvoicing[$eInvoicing['id']]) === 1) {
						$gaps[$eInvoicing['id']] = self::getGapSettledToday($eInvoicing);
					}

					continue;

				}

				if($ePayment['cashflow']->empty()) {
					continue;
				}

				// Une somme qui manque s'écrit du côté du mouvement : au crédit d'un décaissement, au débit d'un encaissement
				$eOperation = $cOperation[$ePayment['accountingHash']];

				$gap = round(match($ePayment['cashflow']['type']) {
					\bank\Cashflow::DEBIT => (float)$eOperation['gapCredit'],
					\bank\Cashflow::CREDIT => (float)$eOperation['gapDebit'],
				}, 2);

				// Seule une somme qui manque est un écart soldé : un total négatif au compte de l'écart ne retire rien de ce qui
				// reste dû
				if($gap <= 0.0) {
					continue;
				}

				// L'écart porté par le mouvement s'écrit aussi au compte de l'écart, contre le compte de la banque : l'export ne
				// solde alors rien de la facture. La commission n'est lue que pour un règlement dont l'écriture porte un écart
				\proof\CashflowLib::fillCommission(new \Collection([$ePayment['cashflow']]));

				if($ePayment->isAccountingGapOnCashflow()) {
					continue;
				}

				$gaps[$eInvoicing['id']][$ePayment['id']] = $gap;

			}

		}

		return array_filter($gaps);

	}

	/**
	 * L'écart que l'export solderait aujourd'hui sur le règlement d'une facture, avec le seuil et les règlements du jour,
	 * pour un règlement que son écriture ne dit pas (getGapSettled()).
	 *
	 * @return array<int, float> L'écart soldé, sous l'identifiant de son règlement, ou rien
	 */
	private static function getGapSettledToday(\invoicing\Invoicing $eInvoicing): array {

		$eInvoicing->expects(['netPriceIncludingVat', 'paymentAmount']);

		$gap = round(abs((float)$eInvoicing['netPriceIncludingVat']) - abs((float)$eInvoicing['paymentAmount']), 2);

		// Les règlements ne se lisent que pour une facture réglée à qui il manque moins que le seuil
		if(
			$gap <= 0.0 or
			round((float)$eInvoicing['paymentAmount'], 2) === 0.0 or
			$gap > \structure\Structure::getConnected()->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax']
		) {
			return [];
		}

		$cPayment = \payment\Payment::model()
			->select(\preaccounting\PaymentLib::getSelectionForDocument())
			->whereStructure(\structure\Structure::getConnected())
			->whereStatus(\payment\Payment::PAID)
			->whereInvoicing($eInvoicing)
			->getCollection();

		$ePayment = $cPayment->first();

		if($cPayment->count() !== 1 or $ePayment['cashflow']->empty()) {
			return [];
		}

		// Le règlement lit sa facture avec ses règlements (Invoicing::acceptManageAccountingGapAutomatically()), sur une
		// copie : l'élément de l'appelant garde sa sélection
		$eDocument = clone $eInvoicing;
		$eDocument['cPayment'] = $cPayment;
		$ePayment['invoicing'] = $eDocument;

		\proof\CashflowLib::fillCommission(new \Collection([$ePayment['cashflow']]));

		if($ePayment->getAccountingGap() === 0.0 or $ePayment->isAccountingGapOnCashflow()) {
			return [];
		}

		return [$ePayment['id'] => $gap];

	}

	/**
	 * Les factures et les avoirs que prend la déclaration de la période `$from` à `$to`, déposée le `$deposit`, et ceux dont
	 * la déduction est perdue. Chaque ligne porte la facture, ce qui a fixé le droit et la part prise :
	 *  - une facture dont le droit est né dans la période, reçue au plus tard au dépôt, encore due à la fin de la période ;
	 *  - une facture dont le droit est né avant la période et que la déclaration de sa période n'a pas pu prendre, reçue
	 *    après son dépôt ou laissée à la période par l'utilisateur : c'est une déduction omise, qui se déclare à part, en
	 *    case 0059, jusqu'au 31 décembre de la deuxième année qui suit l'omission (article 208, I de l'annexe II au CGI),
	 *    et se perd au-delà ;
	 *  - un avoir arrivé au plus tard à la fin de la période, qui rectifie une facture prise et encore due : la déduction se
	 *    rectifie sur la déclaration du mois où la structure en a connaissance (article 271 du CGI, II-3).
	 *
	 * Une facture que l'utilisateur laisse au paiement, déjà tracée par une autre déclaration, ou comptée par la photo
	 * enregistrée d'une autre déclaration encore en brouillon (getDrafted()), n'est pas prise. Une facture dont le droit est
	 * né avant RIGHT_FROM, que l'utilisateur n'a pas laissée à la période, reste à son règlement et se rend à part, sous
	 * `rightFrom`. Une facture ou un avoir que la déclaration prendrait, mais que la photo d'un autre brouillon compte, se
	 * rend à part sous `drafted`, avec ce brouillon (`eDeclarationDrafted`, ses dates) et la part qu'il en compte
	 * (`caughtUp` quand il la compte en déduction omise), tant que ce brouillon n'est ni déposé, ni remis à zéro
	 * (DeclarationLib::delete()), ni réenregistré sans elle. Un avoir dont la facture n'est ni prise ni tracée n'est pas
	 * pris (getCreditNoteCandidate()) et ne s'y rend pas. Un avoir, pris ou sous `drafted`, porte aussi la part de sa
	 * taxe que la limite écarte (`vatBeyondDeduction`).
	 *
	 * @return array{taken: list<array>, lost: list<array>, rightFrom: list<array>, drafted: list<array>}
	 */
	public static function getCandidates(\structure\Structure $eStructure, Declaration $eDeclaration, string $from, string $to, string $deposit): array {

		$deadlineFrom = ((int)mb_substr($deposit, 0, 4) - 2).'-01-01';

		$cInvoicing = \invoicing\InvoicingLib::whereAccountable(\invoicing\Invoicing::model())
			->select(\invoicing\Invoicing::getSelection())
			->whereDirection(\invoicing\Invoicing::IN)
			->whereStatus(\invoicing\Invoicing::SYNCHRONIZED)
			->wherePdpStatus('!=', NULL)
			->wherePdpStatus('!=', \invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY)
			->whereProfile('!=', \invoicing\Invoicing::DEPOSIT)
			->whereHasVat(TRUE)
			->where('paymentStatus IS NULL OR paymentStatus != '.\invoicing\Invoicing::model()->format(\invoicing\Invoicing::NEVER_PAID))
			// Une facture émise trois ans avant le dépôt n'a plus de déduction à rattraper, et se montre perdue jusque-là
			->whereDate('>=', ((int)mb_substr($deposit, 0, 4) - 3).'-01-01')
			->where('DATE(createdAt) <= '.\invoicing\Invoicing::model()->format($deposit))
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		if($cInvoicing->empty()) {
			return ['taken' => [], 'lost' => [], 'rightFrom' => [], 'drafted' => []];
		}

		$traced = self::getTraced($cInvoicing->getIds(), $eDeclaration);
		$draftEntries = self::getDrafted($eDeclaration);
		$paidAfter = self::getPaidAfter($eStructure, $cInvoicing->getIds(), $to, $eDeclaration);
		$cDeclarationDeposited = self::getDeposited();

		$taken = [];
		$lost = [];
		$rightFrom = [];
		$drafted = [];
		$avoirs = [];

		foreach($cInvoicing as $eInvoicing) {

			// Une autofacture reçue est une vente : la structure y est le vendeur
			if($eInvoicing->isBuyer() === FALSE or isset($traced['other'][$eInvoicing['id']])) {
				continue;
			}

			if(self::isReversed($eInvoicing)) {
				$avoirs[] = $eInvoicing;
				continue;
			}

			if($eInvoicing['vatDeductionChoice'] === \invoicing\Invoicing::PAYMENT) {
				continue;
			}

			$right = self::getRight($eInvoicing);
			$ratio = self::getRemainingRatio($eInvoicing, $paidAfter[$eInvoicing['id']] ?? 0.0);

			if($ratio === 0.0) {
				continue;
			}

			$part = self::getTaken($eInvoicing, $right['dates'], $to, $ratio);

			if($part['rightDate'] === NULL or ($part['vat'] === 0.0 and $part['vatAsset'] === 0.0)) {
				continue;
			}

			$candidate = [
				'eInvoicing' => $eInvoicing,
				'rightOrigin' => $right['origin'],
				'caughtUp' => ($part['rightDate'] < $from),
			] + $part;

			if($candidate['caughtUp']) {

				// Un droit né avant RIGHT_FROM, que sa période n'a pas pris, reste à son règlement, sauf choix de l'utilisateur
				if($part['rightDate'] < self::RIGHT_FROM and $eInvoicing['vatDeductionChoice'] !== \invoicing\Invoicing::PERIOD) {
					$rightFrom[] = $candidate;
					continue;
				}

				if(self::isOmitted($eInvoicing, $part['rightDate'], $cDeclarationDeposited) === FALSE) {
					continue;
				}

				if($part['rightDate'] < $deadlineFrom) {
					$lost[] = $candidate;
					continue;
				}

			}

			// Comptée par la photo d'un autre brouillon (getDrafted()), la facture n'est pas prise ici, et se rend à part
			if(isset($draftEntries[$eInvoicing['id']])) {
				$drafted[] = self::getDraftedPart($eInvoicing, $draftEntries[$eInvoicing['id']]);
				continue;
			}

			$taken[$eInvoicing['id']] = $candidate;

		}

		// Ce que chaque facture citée peut encore voir retrancher, une fois déduits les avoirs que fixent une trace ou la
		// photo d'un autre brouillon, et ce que chacun de ces avoirs a pris
		['room' => $room, 'fixed' => $fixed, 'before' => $before] = self::getCreditNoteRoom($cInvoicing, $taken, $traced, $draftEntries, $paidAfter);

		// Deux avoirs de la même période entament la limite dans l'ordre de leur réception, puis de leur identifiant : deux
		// calculs de la même déclaration rendent la même répartition
		usort($avoirs, fn(\invoicing\Invoicing $a, \invoicing\Invoicing $b) => [$a['createdAt'], $a['id']] <=> [$b['createdAt'], $b['id']]);

		foreach($avoirs as $eInvoicing) {

			$candidate = self::getCreditNoteCandidate($eInvoicing, $cInvoicing, $taken, $traced, $paidAfter, $to, $room, $fixed[$eInvoicing['id']] ?? NULL, $before[$eInvoicing['id']] ?? NULL);

			if($candidate === NULL) {
				continue;
			}

			// Compté par la photo d'un autre brouillon, l'avoir se rend à part comme une facture, avec ce que la limite
			// écarte de sa taxe au regard de cette photo
			if(isset($draftEntries[$eInvoicing['id']])) {
				$draftedPart = self::getDraftedPart($eInvoicing, $draftEntries[$eInvoicing['id']]);
				$draftedPart['vatBeyondDeduction'] = round($candidate['vat'] + $candidate['vatAsset'] + $candidate['vatBeyondDeduction'] - $draftedPart['vat'] - $draftedPart['vatAsset'], 2);
				$drafted[] = $draftedPart;
				continue;
			}

			$taken[$eInvoicing['id']] = $candidate;

		}

		return ['taken' => array_values($taken), 'lost' => $lost, 'rightFrom' => $rightFrom, 'drafted' => $drafted];

	}

	/**
	 * Une facture encore due dont le droit est né avant la période est une omission quand une déclaration déposée couvre
	 * la date de son droit sans l'avoir tracée : la taxe déductible dès cette période n'y a pas été portée, et se rattrape
	 * sur la déclaration en cours, ligne 0059, dans le délai de l'article 208, I de l'annexe II au CGI, quel que soit le jour
	 * où la facture a été reçue. Arrivée ici, la facture n'est tracée par aucune déclaration (getCandidates()). Laissée à
	 * la période par l'utilisateur, elle l'est aussi sans déclaration déposée.
	 *
	 * Sans déclaration déposée dans {siteName} pour la période de son droit, elle reste à son règlement. C'est un choix du
	 * produit, pas une règle de droit : la déclaration de cette période, déposée ailleurs, a pu la déduire ou non, et rien
	 * ici ne le dit.
	 *
	 * Écart au texte : le délai de l'article 208, I de l'annexe II au CGI n'est contrôlé que sur la déclaration qui
	 * rattrape. Une facture perdue n'est pas tracée, et son règlement la déduit ensuite ; une facture laissée à son
	 * règlement n'a aucun contrôle de délai. Sans choix de l'utilisateur, aucun droit né avant RIGHT_FROM n'est rattrapé :
	 * aucune facture ne peut être perdue avant le 01/01/2029, le premier droit rattrapé l'étant jusqu'au 31/12/2028. Laissée
	 * à la période par l'utilisateur, une facture au droit né avant RIGHT_FROM est rattrapée ou perdue selon ce délai. Une
	 * facture laissée à son règlement dont le droit est né en 2025 peut être prise hors délai par une déclaration déposée
	 * dès le 01/01/2028 (DEADLINE_UNCHECKED_UNTIL).
	 */
	private static function isOmitted(\invoicing\Invoicing $eInvoicing, string $rightDate, \Collection $cDeclarationDeposited): bool {

		if($eInvoicing['vatDeductionChoice'] === \invoicing\Invoicing::PERIOD) {
			return TRUE;
		}

		foreach($cDeclarationDeposited as $eDeclaration) {

			if($eDeclaration['from'] <= $rightDate and $eDeclaration['to'] >= $rightDate) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Un avoir n'est pris que s'il cite (BT-25) une facture du même fournisseur prise par une déclaration ou par celle-ci,
	 * et encore due à la fin de la période : la taxe d'une facture réglée a été déduite à son règlement, et l'avoir se
	 * régularise au remboursement. Un avoir que fixent sa trace ou la photo d'un autre brouillon reste rendu sur une
	 * facture réglée depuis (getCited()).
	 *
	 * Sa taxe est retranchée dans la limite de ce que les factures citées ont fait déduire, moins ce que les autres avoirs
	 * en ont déjà retranché (`$room`, getCreditNoteRoom()). Le texte atténue une déduction, il ne fait pas reverser au-delà
	 * d'elle : « Corrélativement, le client acheteur assujetti à la TVA est tenu, s'il a déjà opéré la déduction de la
	 * taxe figurant sur la facture initiale, d'atténuer le montant de cette déduction à concurrence de la taxe figurant
	 * sur la note d'avoir. » (BOI-TVA-DED-40-10-20-20170405, § 80). Le BOFiP commente le CGI : pour une période ouverte à
	 * partir du 01/01/2027, la phrase est à relire sous le CIBS.
	 *
	 * La limite est une seule pour la taxe des biens et celle des immobilisations : le même ratio réduit `vat` et
	 * `vatAsset` de l'avoir, quelle que soit la case où la facture citée a porté sa taxe. Le total retranché est arrêté
	 * au centime, sans dépasser ce qui reste, puis coupé entre les deux parts comme la taxe d'une pièce (splitVat()) :
	 * les deux parts ne dépassent jamais ensemble la limite.
	 *
	 * La part que la limite écarte, la taxe de l'avoir moins ce qui est retranché, est rendue sous `vatBeyondDeduction`,
	 * signée comme le flux de l'avoir, et pour un avoir compté par un autre brouillon au regard de sa photo
	 * (getCandidates()). Elle n'est pas tracée. Elle est retranchée au remboursement de l'avoir parce que l'écriture du
	 * remboursement porte la taxe de l'avoir, comme tout remboursement d'un fournisseur en trésorerie, et que la taxe
	 * déjà retranchée n'en est que la trace (getDeducted()). Cette part répond d'ordinaire à une taxe déduite au
	 * règlement : la facture citée, réglée en partie avant la fin de la période, n'a fait déduire à la période que ce qui
	 * restait dû. Quand les avoirs dépassent la taxe des factures qu'ils citent, ce surplus n'atténue aucune déduction, et
	 * aucun texte lu ne dit quoi en faire : le cas n'existe que si les pièces se contredisent, un avoir en double, ou un
	 * avoir qui ne cite pas toutes les factures qu'il rectifie. CREDIT_NOTE_LIMITED est la raison d'un avoir que la
	 * limite écarte ainsi en partie.
	 *
	 * La limite ne compte pas ce que les règlements de la facture citée ont déjà fait déduire, et c'est une limite connue
	 * du calcul. La part de l'avoir qui répond à cette taxe attend le remboursement, alors que le CGI, article 271, II, 3,
	 * fait atténuer la déduction au mois où l'avoir est connu : une facture de 200 € HT (40 €) réglée de 120 €, puis un
	 * avoir de 150 € HT (30 €) reçu le 25/02, laisse 10 d'atténuation au remboursement d'avril au lieu de février
	 * (testCreditNoteOnPartlyPaidInvoice).
	 *
	 * Un avoir que fixent sa trace ou la photo d'un autre brouillon (`$fixedShares`, ce qu'il a pris de chaque facture
	 * citée dans getCreditNoteRoom()) ne retranche rien de `$room` : il est rendu pour ce qu'il a pris, et ne compte pas
	 * contre lui-même. Ce qui restait aux factures citées avant lui est `$fixedBefore`.
	 *
	 * Un avoir que la limite écarte en partie porte sous `creditNoteLimit` ce que l'onglet Factures d'achat en dit
	 * (getCreditNoteLimit()).
	 *
	 * @param array<int, float> $room
	 * @param array<int, float>|null $fixedShares
	 */
	private static function getCreditNoteCandidate(\invoicing\Invoicing $eInvoicing, \Collection $cInvoicing, array $taken, array $traced, array $paidAfter, string $to, array &$room, ?array $fixedShares, ?float $fixedBefore): ?array {

		if(mb_substr($eInvoicing['createdAt'], 0, 10) > $to) {
			return NULL;
		}

		$cited = self::getCited($eInvoicing, $cInvoicing, $taken, $traced, $paidAfter, $fixedShares === NULL);

		if($cited === []) {
			return NULL;
		}

		$origin = ($traced['all'][$cited[0]] ?? $taken[$cited[0]])['rightOrigin'];

		$dates = array_fill_keys($eInvoicing['cLine']->getIds(), $to);
		$part = self::getTaken($eInvoicing, $dates, $to, 1.0);

		// En centimes, pour que les deux parts arrondies tiennent ensemble dans la limite
		$vatCents = (int)round($part['vat'] * 100);
		$vatAssetCents = (int)round($part['vatAsset'] * 100);
		$totalCents = abs($vatCents + $vatAssetCents);

		if($totalCents === 0) {
			return NULL;
		}

		$available = ($fixedShares === NULL) ? array_sum(array_map(fn(int $invoicingId) => $room[$invoicingId] ?? 0.0, $cited)) : array_sum($fixedShares);
		$retainedCents = min($totalCents, (int)round($available * 100));

		if($retainedCents < $totalCents) {
			$sign = (($vatCents + $vatAssetCents) < 0) ? -1 : 1;
			[$vatCentsLimited, $vatAssetCentsLimited] = self::splitVat($retainedCents, $sign * $vatCents, $sign * $vatAssetCents);
			$vatCents = $sign * $vatCentsLimited;
			$vatAssetCents = $sign * $vatAssetCentsLimited;
		}

		if($fixedShares === NULL) {
			self::consumeRoom($room, $cited, $retainedCents / 100);
		}

		return [
			'eInvoicing' => $eInvoicing,
			'rightOrigin' => $origin,
			'caughtUp' => FALSE,
			'rightDate' => mb_substr($eInvoicing['createdAt'], 0, 10),
			'amountExcludingVat' => round($part['amountExcludingVat'] * $retainedCents / $totalCents, 2),
			'vat' => round($vatCents / 100, 2),
			'vatAsset' => round($vatAssetCents / 100, 2),
			'vatBeyondDeduction' => round($part['vat'] + $part['vatAsset'] - ($vatCents + $vatAssetCents) / 100, 2),
			'creditNoteLimit' => ($retainedCents < $totalCents) ? self::getCreditNoteLimit($cInvoicing, $cited, $taken, $traced, $fixedBefore ?? $available) : NULL,
		];

	}

	/**
	 * Ce que l'onglet Factures d'achat dit d'un avoir que la limite écarte en partie : la première facture qu'il cite, la taxe que
	 * les factures citées ont fait déduire avant leur règlement (`deducted`), ce qu'en ont déjà retiré les autres avoirs
	 * (`withdrawn`, ce qui restait avant lui, `$available`, retranché de `deducted`), et si la taxe de tous les avoirs
	 * qui les citent dépasse la leur (`beyond`).
	 *
	 * @param list<int> $cited
	 * @return array{eInvoicingCited: \invoicing\Invoicing, deducted: float, withdrawn: float, beyond: bool}
	 */
	private static function getCreditNoteLimit(\Collection $cInvoicing, array $cited, array $taken, array $traced, float $available): array {

		$deducted = round(array_sum(array_map(fn(int $invoicingId) => abs((float)($traced['all'][$invoicingId] ?? $taken[$invoicingId])['vat'] + (float)($traced['all'][$invoicingId] ?? $taken[$invoicingId])['vatAsset']), $cited)), 2);

		$invoicingVat = round(array_sum(array_map(fn(int $invoicingId) => abs((float)$cInvoicing[$invoicingId]['vat']), $cited)), 2);
		$numbers = array_map(fn(int $invoicingId) => $cInvoicing[$invoicingId]['number'], $cited);

		$creditNotesVat = 0.0;

		foreach($cInvoicing as $eInvoicing) {

			$references = array_column($eInvoicing['raw']['preceding_invoice_references'] ?? [], 'reference');

			if(
				self::isReversed($eInvoicing) and
				$eInvoicing['seller']->is($cInvoicing[$cited[0]]['seller']) and
				array_intersect($numbers, $references) !== []
			) {
				$creditNotesVat += abs((float)$eInvoicing['vat']);
			}

		}

		return [
			'eInvoicingCited' => $cInvoicing[$cited[0]],
			'deducted' => $deducted,
			'withdrawn' => max(0.0, round($deducted - $available, 2)),
			'beyond' => (round($creditNotesVat, 2) > $invoicingVat),
		];

	}

	/**
	 * Les factures que l'avoir cite et qui ont fait déduire leur taxe, tracées ou prises par la déclaration, dans l'ordre
	 * de la liste des factures (date, puis identifiant). Une facture citée est du même fournisseur que l'avoir, et n'est
	 * pas elle-même un avoir. Avec `$due`, elle est encore due à la fin de la période : c'est la condition d'un avoir
	 * que la déclaration prend. Un avoir que fixent sa trace ou la photo d'un autre brouillon a pris sa part quand la
	 * facture était encore due, et la garde sur elle après son règlement.
	 *
	 * @return list<int>
	 */
	private static function getCited(\invoicing\Invoicing $eInvoicing, \Collection $cInvoicing, array $taken, array $traced, array $paidAfter, bool $due): array {

		$references = array_column($eInvoicing['raw']['preceding_invoice_references'] ?? [], 'reference');

		$cited = [];

		foreach($cInvoicing as $eInvoicingCited) {

			if(
				in_array($eInvoicingCited['number'], $references, TRUE) === FALSE or
				$eInvoicingCited['seller']->is($eInvoicing['seller']) === FALSE or
				self::isReversed($eInvoicingCited) or
				($due and self::getRemainingRatio($eInvoicingCited, $paidAfter[$eInvoicingCited['id']] ?? 0.0) === 0.0) or
				(isset($taken[$eInvoicingCited['id']]) === FALSE and isset($traced['all'][$eInvoicingCited['id']]) === FALSE)
			) {
				continue;
			}

			$cited[] = $eInvoicingCited['id'];

		}

		return $cited;

	}

	/**
	 * Ce que chaque facture citée par un avoir peut encore voir retrancher (`room`) : la taxe qu'elle a fait déduire, sa
	 * trace d'abord, comme getOpenParts(), à défaut sa part prise par la déclaration, moins ce qu'en ont retranché les
	 * avoirs que fixent une trace, puis la photo d'un autre brouillon, dans l'ordre de leur réception. Une trace d'une
	 * déclaration déposée ne se récrit pas : elle prend sa part la première. Ce que chacun de ces avoirs a pris de chaque
	 * facture est rendu sous `fixed`.
	 *
	 * Un avoir qui cite plusieurs factures retranche sa taxe facture par facture, dans l'ordre de la liste des factures
	 * (getCited()), chacune jusqu'à ce qu'il lui reste : un autre avoir qui cite l'une d'elles ne compte que ce qui a été
	 * retranché d'elle. La répartition d'un avoir fixé est refaite à chaque calcul, elle n'est pas enregistrée : elle
	 * suit l'ordre des factures et des avoirs, pas l'ordre dans lequel les déclarations ont été déposées.
	 *
	 * Ce qui restait aux factures citées avant chacun de ces avoirs est rendu sous `before`.
	 *
	 * @return array{room: array<int, float>, fixed: array<int, array<int, float>>, before: array<int, float>}
	 */
	private static function getCreditNoteRoom(\Collection $cInvoicing, array $taken, array $traced, array $draftEntries, array $paidAfter): array {

		$room = [];

		foreach($cInvoicing as $eInvoicing) {

			if(self::isReversed($eInvoicing) === FALSE) {
				$part = $traced['all'][$eInvoicing['id']] ?? $taken[$eInvoicing['id']] ?? NULL;
				if($part !== NULL) {
					$room[$eInvoicing['id']] = round(abs((float)$part['vat'] + (float)$part['vatAsset']), 2);
				}
			}

		}

		$fixedAmounts = [];

		foreach($cInvoicing as $eInvoicing) {

			if(self::isReversed($eInvoicing) === FALSE) {
				continue;
			}

			$part = $traced['all'][$eInvoicing['id']] ?? $draftEntries[$eInvoicing['id']]['entry'] ?? NULL;

			if($part !== NULL) {
				$fixedAmounts[] = [$eInvoicing, round(abs((float)$part['vat'] + (float)$part['vatAsset']), 2)];
			}

		}

		usort($fixedAmounts, fn(array $a, array $b) => [isset($traced['all'][$a[0]['id']]) ? 0 : 1, $a[0]['createdAt'], $a[0]['id']] <=> [isset($traced['all'][$b[0]['id']]) ? 0 : 1, $b[0]['createdAt'], $b[0]['id']]);

		$fixed = [];
		$before = [];

		foreach($fixedAmounts as [$eInvoicing, $amount]) {
			$cited = self::getCited($eInvoicing, $cInvoicing, $taken, $traced, $paidAfter, FALSE);
			$before[$eInvoicing['id']] = round(array_sum(array_map(fn(int $invoicingId) => $room[$invoicingId] ?? 0.0, $cited)), 2);
			$fixed[$eInvoicing['id']] = self::consumeRoom($room, $cited, $amount);
		}

		return ['room' => $room, 'fixed' => $fixed, 'before' => $before];

	}

	/**
	 * Retranche `$amount` de ce qui reste aux factures citées, dans leur ordre, chacune jusqu'à ce qu'il lui reste, et
	 * rend ce qui a été retranché de chacune.
	 *
	 * @param array<int, float> $room
	 * @param list<int> $cited
	 * @return array<int, float>
	 */
	private static function consumeRoom(array &$room, array $cited, float $amount): array {

		$shares = [];

		foreach($cited as $invoicingId) {

			$shares[$invoicingId] = min($room[$invoicingId] ?? 0.0, $amount);
			$room[$invoicingId] = round(($room[$invoicingId] ?? 0.0) - $shares[$invoicingId], 2);
			$amount = round($amount - $shares[$invoicingId], 2);

		}

		return $shares;

	}

	/**
	 * Les traces des factures, celles d'une autre déclaration à part : une facture tracée ailleurs n'est plus candidate.
	 *
	 * @return array{other: array<int, true>, all: array<int, array>}
	 */
	private static function getTraced(array $invoicingIds, Declaration $eDeclaration): array {

		$cDeclarationPurchase = DeclarationPurchase::model()
			->select(['declaration', 'invoicing', 'rightOrigin', 'vat', 'vatAsset'])
			->whereInvoicing('IN', $invoicingIds)
			->getCollection();

		$traced = ['other' => [], 'all' => []];

		foreach($cDeclarationPurchase as $eDeclarationPurchase) {

			$invoicingId = $eDeclarationPurchase['invoicing']['id'];

			if($eDeclarationPurchase['declaration']->is($eDeclaration) === FALSE) {
				$traced['other'][$invoicingId] = TRUE;
			}

			$traced['all'][$invoicingId] ??= ['rightOrigin' => $eDeclarationPurchase['rightOrigin'], 'vat' => 0.0, 'vatAsset' => 0.0];
			$traced['all'][$invoicingId]['vat'] += $eDeclarationPurchase['vat'];
			$traced['all'][$invoicingId]['vatAsset'] += $eDeclarationPurchase['vatAsset'];

		}

		return $traced;

	}

	/**
	 * Le contrôle du délai sur le règlement est-il dû, à `$today` ou aujourd'hui ? Vrai à partir de
	 * DEADLINE_NOTICE_IN_MONTHS mois avant DEADLINE_UNCHECKED_UNTIL : DeclarationPurchaseTest::testDeadlineUncheckedUntil()
	 * rougit alors.
	 */
	public static function isDeadlineCheckDue(?string $today = NULL): bool {

		$today ??= \Clock::date();

		return ($today >= date('Y-m-d', strtotime(self::DEADLINE_UNCHECKED_UNTIL.' - '.self::DEADLINE_NOTICE_IN_MONTHS.' months')));

	}

	/**
	 * Les factures et les avoirs que la photo enregistrée d'une autre déclaration encore en brouillon compte
	 * (getCollectedTaken()), avec cette déclaration et ce que sa photo en compte. Le brouillon d'une déclaration rouverte compte encore ce qu'elle a
	 * tracé.
	 *
	 * C'est un choix du produit contre le double compte, pas une règle de droit : une facture n'est comptée que par une
	 * déclaration à la fois, et le premier enregistrement gagne, quel que soit l'ordre des périodes. La taxe a sa place
	 * de droit sur la déclaration du mois où le droit est né (article 271 du CGI, I-3, jusqu'au 31/12/2026 ; article
	 * L224-2 du CIBS pour une période ouverte à partir du 01/01/2027). La ligne 0059 d'une période postérieure porte une
	 * taxe « dont la déduction a été omise » sur la déclaration de cette période (article 208, I de l'annexe II au CGI) :
	 * elle n'est exacte que si la déclaration de la période du droit est déposée sans la facture.
	 *
	 * Deux bornes à ce choix :
	 *  - OTF laisse déposer la déclaration d'une période postérieure avant celle de la période du droit : ni le dépôt à la
	 *    main (DeclarationLib::declare(), Declaration::acceptDeclare()) ni les contrôles de l'envoi EDI ne regardent
	 *    l'ordre des périodes. Mars enregistré le premier part alors avec sa ligne 0059 quand février n'a encore rien
	 *    omis ;
	 *  - une déclaration préparée dans OTF puis déposée ailleurs, avec ses chiffres, sans être marquée déposée ici, reste
	 *    un brouillon : sa taxe est déduite hors de OTF, et de nouveau à son règlement. Une facture ou un avoir que ce
	 *    brouillon compte se rend sous la clé `drafted` de getCandidates(), avec ce brouillon, tant qu'il n'est ni déposé,
	 *    ni remis à zéro, ni réenregistré sans elle.
	 *
	 * @return array<int, array{eDeclaration: Declaration, entry: array}>
	 */
	private static function getDrafted(Declaration $eDeclaration): array {

		$cDeclaration = Declaration::model()
			->select(['id', 'from', 'to', 'collectedData'])
			->whereStatus(Declaration::DRAFT)
			->whereCollectedData('!=', NULL)
			->whereId('!=', $eDeclaration, if: $eDeclaration->exists())
			->getCollection();

		$drafted = [];

		foreach($cDeclaration as $eDeclarationDraft) {
			// Un brouillon enregistré avant la liste, ou hors de la trésorerie assujettie, n'en porte pas
			foreach($eDeclarationDraft['collectedData'][self::COLLECTED_KEY] ?? [] as $entry) {
				$drafted[$entry['invoicing']] = [
					'eDeclaration' => new Declaration(['id' => $eDeclarationDraft['id'], 'from' => $eDeclarationDraft['from'], 'to' => $eDeclarationDraft['to']]),
					'entry' => $entry,
				];
			}
		}

		return $drafted;

	}

	/**
	 * La part qu'un autre brouillon compte, au format des candidates, avec ce brouillon (`eDeclarationDrafted`) : les
	 * montants sont ceux de sa photo, qui sont ceux qu'il déposera.
	 *
	 * @param array{eDeclaration: Declaration, entry: array} $draftEntry
	 */
	private static function getDraftedPart(\invoicing\Invoicing $eInvoicing, array $draftEntry): array {

		$entry = $draftEntry['entry'];

		return [
			'eInvoicing' => $eInvoicing,
			'eDeclarationDrafted' => $draftEntry['eDeclaration'],
			'rightOrigin' => $entry['rightOrigin'],
			'rightDate' => $entry['rightDate'],
			'caughtUp' => (bool)$entry['caughtUp'],
			'amountExcludingVat' => (float)$entry['amountExcludingVat'],
			'vat' => (float)$entry['vat'],
			'vatAsset' => (float)$entry['vatAsset'],
		];

	}

	/**
	 * Les règlements de chaque facture datés après le `$to`, à la date que l'import leur donne
	 * (`preaccounting\FecPaymentLib::getPaymentDate()`). Ils vivent dans la base commune : lus à part, bornés par la
	 * structure, l'identifiant d'une facture n'étant unique que dans sa base.
	 *
	 * Un règlement dont une autre déclaration a déjà compté la taxe à son écriture n'est plus dû à la fin de la période :
	 * une déclaration de la période de livraison déposée après celle du règlement ne déduit pas une seconde fois ce que la
	 * seconde a déduit. La taxe a alors été déduite une fois, sur la période du règlement et sur une ligne ordinaire :
	 * c'est une déduction tardive, sans inscription distincte, déjà déposée. Rien ne la régularise ici.
	 *
	 * Un règlement qui solde sa facture par écart solde aussi l'écart (getGapSettled()) : daté dans la période, ou pris par
	 * une autre déclaration qui en a déduit toute la taxe, l'écart se retire de ce que la facture doit encore. Daté après
	 * et compté ici pour son montant, il laisse la facture due en entier à la fin de la période.
	 *
	 * @return array<int, float>
	 */
	private static function getPaidAfter(\structure\Structure $eStructure, array $invoicingIds, string $to, Declaration $eDeclaration): array {

		$cPayment = \payment\Payment::model()
			->select(self::getPaymentSelection())
			->whereStructure($eStructure)
			->whereStatus(\payment\Payment::PAID)
			->whereInvoicing('IN', $invoicingIds)
			->getCollection();

		$hashes = array_values(array_filter($cPayment->getColumn('accountingHash')));

		$hashesDeclared = ($hashes === []) ? [] : \journal\Operation::model()
			->select('hash')
			->whereHash('IN', $hashes)
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%')
			->whereVatDeclaration('!=', NULL)
			->whereVatDeclaration('!=', $eDeclaration, if: $eDeclaration->exists())
			->group('hash')
			->getColumn('hash');

		$paidAfter = [];
		$paymentsAfter = [];

		foreach($cPayment as $ePayment) {

			if(
				\preaccounting\FecPaymentLib::getPaymentDate($ePayment) <= $to or
				in_array($ePayment['accountingHash'], $hashesDeclared, TRUE)
			) {
				continue;
			}

			$invoicingId = $ePayment['invoicing']['id'];
			$paidAfter[$invoicingId] = ($paidAfter[$invoicingId] ?? 0.0) + (float)$ePayment['amountIncludingVat'];
			$paymentsAfter[$ePayment['id']] = TRUE;

		}

		$invoicingIds = array_values(array_unique($cPayment->getColumnCollection('invoicing')->getIds()));

		$cInvoicing = ($invoicingIds === []) ? new \Collection() : \invoicing\Invoicing::model()
			->select(\invoicing\Invoicing::getSelection())
			->whereId('IN', $invoicingIds)
			->getCollection();

		foreach(self::getGapSettled($eStructure, $cInvoicing) as $invoicingId => $gaps) {

			foreach($gaps as $paymentId => $gap) {

				if(isset($paymentsAfter[$paymentId]) === FALSE) {
					$paidAfter[$invoicingId] = round(($paidAfter[$invoicingId] ?? 0.0) - $gap, 2);
				}

			}

		}

		return $paidAfter;

	}

	/** Ce qu'il faut d'un règlement pour le dater comme l'import (`preaccounting\FecPaymentLib::getPaymentDate()`). */
	private static function getPaymentSelection(): array {

		return [
			'id', 'source', 'amountIncludingVat', 'paidAt', 'methodName', 'accountingHash',
			'sale' => ['deliveredAt'],
			'invoice' => ['date'],
			'invoiceFinal',
			'invoicing' => ['date'],
			'cashflow' => ['date'],
		];

	}

	private static function getDeposited(): \Collection {

		return Declaration::model()
			->select(['id', 'from', 'to', 'declaredAt'])
			->whereDeclaredAt('!=', NULL)
			->getCollection();

	}

	/**
	 * La part des factures que les cases de la déclaration lisent, au format des taxes du contexte (`VatLib::getContext()`) :
	 * la taxe de la période par compte, 44566 et 44562, que les cases 0702 et 0703 ajoutent ; la taxe rattrapée, case
	 * 0059 ; la taxe des avoirs par compte, en positif, que le 3517-AGR range en ligne 14 et rend aux lignes 17 et 18
	 * (`Ca12a_2025Lib::vatReversalWithCredits()`).
	 *
	 * Une déclaration déposée lit ses traces, une déclaration encore ouverte ses traces puis ses candidates neuves
	 * (getOpenParts()). Seule la trésorerie assujettie a des candidates : l'engagement écrit la taxe à la date de la
	 * facture.
	 *
	 * @return array{period: array, caughtUp: array, credits: array<string, float>}
	 */
	public static function getContext(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Search $search): array {

		$context = ['period' => [], 'caughtUp' => [], 'credits' => []];

		$parts = self::getParts($eStructure, $eFinancialYear, $search);

		if($parts === NULL) {
			return $context;
		}

		foreach($parts as $part) {

			$key = $part['caughtUp'] ? 'caughtUp' : 'period';

			foreach([\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 'vat', \account\AccountSetting::VAT_ASSET_CLASS => 'vatAsset'] as $account => $property) {

				$amount = (float)$part[$property];

				if($amount === 0.0) {
					continue;
				}

				$context[$key][$account]['all']['amount'] = round(($context[$key][$account]['all']['amount'] ?? 0.0) + $amount, 2);

				if($amount < 0) {
					$context['credits'][$account] = round(($context['credits'][$account] ?? 0.0) - $amount, 2);
				}

			}

		}

		// La taxe déjà déduite qu'un règlement porte encore au 44566 ou au 44562 ne se déduit pas une seconde fois. Elle se
		// retire là où l'écriture du règlement la fait compter (VatLib::getCaughtUpTaxes()) : la période, le rattrapage, ou
		// aucune case quand le délai de l'omission est passé
		if(DeclarationPurchase::model()->exists()) {

			foreach(self::getPaidDeducted($eStructure, $search) as $line) {

				if($line['date'] >= $search->get('minDate')) {
					$key = 'period';
				} else if($line['date'] >= VatLib::getDeductionDeadlineFrom($search)) {
					$key = 'caughtUp';
				} else {
					continue;
				}

				$context[$key][$line['account']]['paid']['amount'] = round(($context[$key][$line['account']]['paid']['amount'] ?? 0.0) - $line['amount'], 2);

			}

		}

		return $context;

	}

	/**
	 * Ce que les cases de la déclaration lisent, au format des candidates (getCandidates()), NULL quand la recherche ne lit
	 * rien : ses traces quand elle est déposée ; quand elle est encore ouverte, ses traces d'abord, pour le montant tracé,
	 * puis les candidates des autres factures (getOpenParts()). Une trace ne se recalcule pas : une déclaration rouverte
	 * compte encore ce qu'elle a déduit, même quand un règlement de la période connu depuis son dépôt solde la facture, la
	 * part de ce règlement sortant déjà des cases (getPaidDeducted()).
	 *
	 * @return ?list<array{eInvoicing: \invoicing\Invoicing, rightOrigin: string, rightDate: string, caughtUp: bool, amountExcludingVat: float, vat: float, vatAsset: float}>
	 */
	private static function getParts(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Search $search): ?array {

		if($search->isFiltered('vatDeclaration')) {
			return self::getTracedParts($search->get('vatDeclaration'));
		}

		if($search->isFiltered('vatPendingFrom') === FALSE or self::isConcerned($eStructure, $eFinancialYear, $search->get('maxDate')) === FALSE) {
			return NULL;
		}

		// La période d'une déclaration qui n'est pas encore créée n'a pas de brouillon
		$eDeclaration = $search->isFiltered('vatDeclarationDraft') ? $search->get('vatDeclarationDraft') : new Declaration();

		return self::getOpenParts($eDeclaration, self::getCandidates($eStructure, $eDeclaration, $search->get('minDate'), $search->get('maxDate'), \Clock::date())['taken']);

	}

	/**
	 * Les parts d'une déclaration encore ouverte : ses traces d'abord, pour le montant tracé, puis les candidates `$taken`
	 * (getCandidates()) des factures qu'elle n'a pas tracées. Une trace ne se recalcule pas : une déclaration rouverte
	 * compte encore ce qu'elle a déduit.
	 *
	 * En comptabilité complète, une déclaration déposée se réenregistre sans être rouverte (DeclarationLib::saveCerfa()),
	 * et ce premier enregistrement prend sa recherche quand elle est encore déposée : sa photo ne compte que ses traces,
	 * pas une facture arrivée depuis. L'écran de la déclaration montre l'écart (VatLib::getAccountingChanges()), l'envoi
	 * EDI la refuse (`accountingChanged`) et un second enregistrement la compte. Déposée à la main dans cet état, la
	 * facture est rattrapée par la période suivante en déduction omise si son droit est né à partir de RIGHT_FROM (ou
	 * qu'elle est laissée à la période), dans le délai de l'article 208, I de l'annexe II au CGI, et qu'elle est encore
	 * due (getCandidates()) ; sinon sa taxe est déduite à son règlement.
	 *
	 * @param list<array> $taken
	 * @return list<array>
	 */
	private static function getOpenParts(Declaration $eDeclaration, array $taken): array {

		$parts = $eDeclaration->exists() ? self::getTracedParts($eDeclaration) : [];
		$invoicingIds = array_map(fn(array $part) => $part['eInvoicing']['id'], $parts);

		foreach($taken as $candidate) {

			if(in_array($candidate['eInvoicing']['id'], $invoicingIds, TRUE) === FALSE) {
				$parts[] = $candidate;
			}

		}

		return $parts;

	}

	/**
	 * Les factures que compte l'enregistrement de la déclaration, pour la photo de la comptabilité qu'il prend
	 * (`DeclarationLib::saveCerfa()`, colonne collectedData) sous la clé COLLECTED_KEY. Le dépôt trace cette liste et
	 * rien d'autre (attachDeclaration()) : les cases déposées sont celles de cet enregistrement, et une facture arrivée
	 * depuis n'y est pas.
	 *
	 * Chaque entrée porte ce que la trace écrit, l'identifiant de la facture et ses montants, aucune donnée qui nomme
	 * quelqu'un. La liste suit l'ordre des identifiants : l'envoi compare la photo de la déclaration contrôlée à celle
	 * qu'il relit sous verrou. Vide hors de la trésorerie assujettie, qui
	 * n'a pas de liste.
	 *
	 * Elle se lit par la même règle que les cases (getParts()), dans une lecture à part, comme la photo des cases se
	 * lit à part des cases enregistrées : les deux se prennent dans la même requête, avant la transaction.
	 *
	 * @return array{}|array{declarationPurchase: list<array{invoicing: int, rightOrigin: string, rightDate: string, caughtUp: bool, amountExcludingVat: float, vat: float, vatAsset: float}>}
	 */
	public static function getCollectedTaken(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Search $search): array {

		if(self::isConcerned($eStructure, $eFinancialYear, $search->get('maxDate')) === FALSE) {
			return [];
		}

		$taken = [];

		foreach(self::getParts($eStructure, $eFinancialYear, $search) ?? [] as $part) {

			$taken[] = [
				'invoicing' => $part['eInvoicing']['id'],
				'rightOrigin' => $part['rightOrigin'],
				'rightDate' => $part['rightDate'],
				'caughtUp' => $part['caughtUp'],
				'amountExcludingVat' => $part['amountExcludingVat'],
				'vat' => $part['vat'],
				'vatAsset' => $part['vatAsset'],
			];

		}

		usort($taken, fn(array $a, array $b) => $a['invoicing'] <=> $b['invoicing']);

		return [self::COLLECTED_KEY => $taken];

	}

	/**
	 * La déduction sur la période du droit ne concerne que la trésorerie assujettie. La déclaration de TVA n'a l'onglet
	 * Factures d'achat que sur une période dont l'exercice l'est.
	 */
	public static function isConcerned(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $date): bool {

		return (
			$eFinancialYear->isAccrualEnabled() === FALSE and
			\structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $date) === TRUE
		);

	}

	/**
	 * Écrit les traces des factures que le dernier enregistrement de la déclaration a comptées (getCollectedTaken()),
	 * pour les montants qu'il a comptés, quand elle prend ses écritures (`DeclarationLib::attachOperations()`), sous le
	 * verrou de la déclaration. Les cases déposées sont celles de cet enregistrement : une facture arrivée ou devenue
	 * candidate depuis n'est pas tracée, et suit ensuite sa règle (isOmitted(), sinon son règlement). Un enregistrement
	 * sans liste, antérieur à elle ou hors de la trésorerie assujettie, ne trace rien.
	 *
	 * Une facture déjà tracée par cette déclaration le reste, telle qu'elle a été prise : une déclaration rouverte puis
	 * déposée de nouveau ne la reprend pas. Une facture qu'une autre déclaration a tracée depuis l'enregistrement n'est pas
	 * tracée : une facture n'est comptée que par une déclaration à la fois (getDrafted()), et seuls deux enregistrements
	 * concurrents, chacun lisant les candidates avant que l'autre ait écrit sa photo, peuvent la compter deux fois. Les
	 * cases déposées sont alors celles de la photo, qui comptent la taxe une seconde fois sans trace pour le dire. Avant ce
	 * second dépôt, la comptabilité recalculée de la seconde déclaration n'est plus sa photo (VatLib::getAccountingChanges()),
	 * ce que l'envoi EDI refuse et que l'écran de la déclaration montre.
	 *
	 * Le régime n'est pas relu au dépôt : la trace suit la photo, dont les cases sont celles qui partent. La tenue ne change
	 * plus après la première écriture de l'exercice (FinancialYearLib::getPropertiesUpdate()), mais l'assujettissement peut
	 * changer à une date par la configuration de la structure, entre l'enregistrement et le dépôt, sans supprimer le
	 * brouillon : le dépôt trace alors la facture et constate la taxe (writeEntry()), et la comptabilité recalculée n'est
	 * plus la photo.
	 */
	public static function attachDeclaration(Declaration $eDeclaration): void {

		DeclarationPurchase::model()->beginTransaction();

			// Relue sous verrou : un enregistrement entre la lecture de l'appelant et le dépôt changerait la liste
			$collectedData = Declaration::model()
				->select('collectedData')
				->whereId($eDeclaration)
				->option('for-update')
				->getValue('collectedData');

			// Une photo prise avant la liste, ou hors de la trésorerie assujettie, n'en porte pas
			$taken = $collectedData[self::COLLECTED_KEY] ?? [];

			if($taken === []) {
				DeclarationPurchase::model()->commit();
				return;
			}

			// Une copie de la structure emporte la photo sans les factures électroniques
			// (`invoicing\PortabilityObserverLib::getExportModulesOut()`) : une facture qui n'est pas dans la base n'a rien à tracer
			$invoicingIds = \invoicing\Invoicing::model()
				->select('id')
				->whereId('IN', array_column($taken, 'invoicing'))
				->getColumn('id');

			$invoicingIdsTraced = DeclarationPurchase::model()
				->select(['invoicing'])
				->whereInvoicing('IN', $invoicingIds)
				->option('for-update')
				->getColumn('invoicing')
				->getIds();

			foreach($taken as $entry) {

				if(in_array($entry['invoicing'], $invoicingIds) === FALSE or in_array($entry['invoicing'], $invoicingIdsTraced)) {
					continue;
				}

				self::create(new DeclarationPurchase([
					'declaration' => $eDeclaration,
					'invoicing' => new \invoicing\Invoicing(['id' => $entry['invoicing']]),
					'rightOrigin' => $entry['rightOrigin'],
					'rightDate' => $entry['rightDate'],
					'caughtUp' => $entry['caughtUp'],
					'amountExcludingVat' => $entry['amountExcludingVat'],
					'vat' => $entry['vat'],
					'vatAsset' => $entry['vatAsset'],
				]));

			}

		DeclarationPurchase::model()->commit();

	}

	/**
	 * Un envoi rejeté libère les traces d'une déclaration qui n'a jamais été déposée. Celle d'une déclaration rouverte
	 * après un dépôt restent : le dépôt les a prises, et rien ne distingue celles qu'un envoi suivant aurait ajoutées.
	 */
	public static function release(Declaration $eDeclaration): void {

		$eDeclarationRead = Declaration::model()
			->select(['declaredAt'])
			->whereId($eDeclaration)
			->get();

		if($eDeclarationRead['declaredAt'] !== NULL) {
			return;
		}

		// Rouverte au livre des recettes (DeclarationLib::reopen()), la déclaration a perdu sa date de dépôt, mais pas le
		// dépôt lui-même : ses traces sont celles de la taxe que l'administration a reçue
		if(DeclarationHistory::model()->whereDeclaration($eDeclaration)->whereAction(DeclarationHistory::DECLARE)->exists()) {
			return;
		}

		self::deleteByDeclaration($eDeclaration);

	}

	public static function deleteByDeclaration(Declaration $eDeclaration): void {

		$cDeclarationPurchase = DeclarationPurchase::model()
			->select('id')
			->whereDeclaration($eDeclaration)
			->getCollection();

		foreach($cDeclarationPurchase as $eDeclarationPurchase) {
			self::delete($eDeclarationPurchase);
		}

	}

	public static function deleteByFinancialYear(\financialYear\FinancialYear $eFinancialYear): void {

		$cDeclarationPurchase = DeclarationPurchase::model()
			->select('id')
			->whereDeclaration('IN', new DeclarationModel()->select('id')->whereFinancialYear($eFinancialYear)->getSql())
			->getCollection();

		foreach($cDeclarationPurchase as $eDeclarationPurchase) {
			self::delete($eDeclarationPurchase);
		}

	}


	/**
	 * La taxe que les déclarations ont déjà déduite, que chaque règlement d'une facture tracée solde, par règlement, dans
	 * le sens de la pièce : 44566 sous `vat`, 44562 sous `vatAsset`. Une part garde son signe quand la trace en porte deux,
	 * un taux dont les acomptes repris dépassent la taxe (getTaken()) : chaque règlement en porte alors une part du même
	 * signe, comme l'export la lui fait porter, et la somme de ses parts est ce qu'il solde de la trace. Un règlement solde la trace quand la trace ne le savait
	 * pas, quelle que soit sa date : la trace vaut la part encore due à la fin de la période telle que le compte la
	 * voyait (getCandidates()), et seul un règlement que ce compte a vu en a déjà retiré sa part.
	 *  - Un règlement daté après la fin de la période solde la trace, au prorata de ce qui restait dû à cette date.
	 *  - Un règlement daté dans la période, connu après le compte, en solde ce que le compte refait aujourd'hui ne prend
	 *    plus : la différence entre la trace et la même part recalculée sur les règlements du jour (getCovered()). Elle
	 *    revient aux règlements de la période les plus récents, ceux que le compte n'a pas pu voir, dans la limite de la
	 *    taxe que chacun porte.
	 * Le dernier règlement d'une facture soldée prend le reste, pour que la taxe déduite se solde au centime. Le prorata
	 * d'un règlement partiel ne porte aucune règle de droit : il répartit la taxe déduite comme le règlement répartit le
	 * prix : un règlement partiel prend la taxe qu'il porte, celle de la pièce au prorata de son montant, coupée comme la
	 * trace sur ses parts signées (splitVat()), dans la limite de ce qui reste de la trace. Un règlement qui solde sa facture par
	 * écart compte pour son montant augmenté de l'écart (getGapSettled()), et la facture est alors soldée. Un règlement
	 * daté après la période, qu'une déclaration déposée avant la trace a compté, ne compte pour rien
	 * (getCountedBeforeTrace()).
	 *
	 * @return array<int, array{vat: float, vatAsset: float}>
	 */
	public static function getDeducted(\structure\Structure $eStructure, \invoicing\Invoicing $eInvoicing): array {
		return self::getDeductedByInvoicing($eStructure, [$eInvoicing['id']])[$eInvoicing['id']] ?? [];
	}

	/**
	 * getDeducted() pour plusieurs factures, en un nombre de requêtes qui ne dépend pas de leur nombre : les traces, les
	 * factures, leurs règlements, leurs écarts soldés et les déclarations qui ont compté ces règlements se lisent pour
	 * toutes à la fois.
	 *
	 * @param list<int> $invoicingIds
	 * @return array<int, array<int, array{vat: float, vatAsset: float}>> Par facture tracée, la part de chaque règlement
	 */
	public static function getDeductedByInvoicing(\structure\Structure $eStructure, array $invoicingIds): array {

		if($invoicingIds === []) {
			return [];
		}

		$cDeclarationPurchaseByInvoicing = DeclarationPurchase::model()
			->select(['id', 'vat', 'vatAsset', 'invoicing', 'createdAt', 'declaration' => ['from', 'to']])
			->whereInvoicing('IN', $invoicingIds)
			->getCollection(index: ['invoicing', 'id']);

		if($cDeclarationPurchaseByInvoicing->empty()) {
			return [];
		}

		$tracedIds = array_keys($cDeclarationPurchaseByInvoicing->getArrayCopy());

		$cInvoicing = \invoicing\Invoicing::model()
			->select(\invoicing\Invoicing::getSelection())
			->whereId('IN', $tracedIds)
			->getCollection(index: 'id');

		// Base commune : les règlements se lisent à part, par les factures que les traces nomment
		$cPaymentByInvoicing = \payment\Payment::model()
			->select(self::getPaymentSelection())
			->whereStructure($eStructure)
			->whereStatus(\payment\Payment::PAID)
			->whereInvoicing('IN', $tracedIds)
			->getCollection(index: ['invoicing', 'id']);

		$gapSettledByInvoicing = self::getGapSettled($eStructure, $cInvoicing);
		$countedBefore = self::getCountedBeforeTrace($cDeclarationPurchaseByInvoicing, $cPaymentByInvoicing);

		$deducted = [];

		foreach($cInvoicing as $invoicingId => $eInvoicing) {

			$deducted[$invoicingId] = self::computeDeducted(
				$eInvoicing,
				$cDeclarationPurchaseByInvoicing[$invoicingId],
				$cPaymentByInvoicing[$invoicingId] ?? new \Collection(),
				$gapSettledByInvoicing[$invoicingId] ?? [],
				$countedBefore
			);

		}

		return array_filter($deducted, fn(array $shares) => $shares !== []);

	}

	/**
	 * La part de chaque règlement qui débite le 44586 plutôt que le 44585, positive, dans le sens de la pièce comme sa part
	 * déduite (getDeducted()) : la constatation qui a crédité le 44586 (writeFinding()) se solde au même compte. Le
	 * règlement débite le compte que la trace nomme. La part créditée se prend sur les règlements datés après la fin de
	 * l'exercice de la clôture, dans l'ordre de leur date : un règlement antérieur était déduit de la dette que la clôture a
	 * constatée. Un règlement dont la pièce, écrite avant la constatation, a déjà basculé le 44586 n'en prend rien :
	 * la constatation a retiré ce qu'il avait basculé (getSwitchedBeforeFinding()).
	 *
	 * @param array<int, array<int, array{vat: float, vatAsset: float}>> $deductedByInvoicing Les parts de getDeductedByInvoicing()
	 * @return array<int, array<int, float>> Par facture, la part de chaque règlement, les règlements sans part absents
	 */
	public static function getAccruedByInvoicing(\structure\Structure $eStructure, array $deductedByInvoicing): array {

		if($deductedByInvoicing === []) {
			return [];
		}

		$cDeclarationPurchase = DeclarationPurchase::model()
			->select(['invoicing', 'vatAccrued', 'hash'])
			->whereInvoicing('IN', array_keys($deductedByInvoicing))
			->whereVatAccrued('!=', 0.0)
			->getCollection();

		if($cDeclarationPurchase->empty()) {
			return [];
		}

		$accrued = [];
		$hashFinding = [];

		foreach($cDeclarationPurchase as $eDeclarationPurchase) {

			$invoicingId = $eDeclarationPurchase['invoicing']['id'];

			$accrued[$invoicingId] = round(($accrued[$invoicingId] ?? 0.0) + abs((float)$eDeclarationPurchase['vatAccrued']), 2);
			$hashFinding[$invoicingId] ??= $eDeclarationPurchase['hash'];

		}

		// La constatation, son exercice et sa première ligne : la pièce d'un règlement écrite avant elle a un identifiant plus petit
		$findings = [];

		foreach(\journal\Operation::model()
			->select(['hash', 'financialYear', 'first' => new \Sql('MIN(id)', 'int')])
			->whereHash('IN', array_values(array_unique($hashFinding)))
			->group(['hash', 'financialYear'])
			->getCollection() as $eOperation) {

			$findings[$eOperation['hash']] = ['financialYear' => $eOperation['financialYear']['id'], 'first' => $eOperation['first']];

		}

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();
		$cAccrualByInvoicing = \financialYear\AccrualLib::getByInvoicing(array_keys($accrued));

		$paymentIds = [];

		foreach(array_keys($accrued) as $invoicingId) {
			$paymentIds = array_merge($paymentIds, array_keys($deductedByInvoicing[$invoicingId] ?? []));
		}

		if($paymentIds === []) {
			return [];
		}

		// Base commune : les règlements se lisent à part, par leurs identifiants
		$cPayment = \payment\Payment::model()
			->select(self::getPaymentSelection())
			->whereStructure($eStructure)
			->whereId('IN', $paymentIds)
			->getCollection(index: 'id');

		$hashes = array_values(array_filter($cPayment->getColumn('accountingHash')));
		$switching = [];

		if($hashes !== []) {

			foreach(\journal\Operation::model()
				->select(['hash', 'first' => new \Sql('MIN(id)', 'int')])
				->whereHash('IN', $hashes)
				->whereAccountLabel('LIKE', \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS.'%')
				->group('hash')
				->getCollection() as $eOperation) {

				$switching[$eOperation['hash']] = $eOperation['first'];

			}

		}

		$result = [];

		foreach($accrued as $invoicingId => $left) {

			$finding = $findings[$hashFinding[$invoicingId]] ?? NULL;

			if($finding === NULL or $cFinancialYear->offsetExists($finding['financialYear']) === FALSE) {
				continue;
			}

			$endFinding = $cFinancialYear[$finding['financialYear']]['endDate'];

			// La fin de l'exercice de la clôture : le dernier qui a constaté la facture, au plus celui de la constatation
			$endClosing = NULL;

			foreach($cAccrualByInvoicing[$invoicingId] ?? [] as $eAccrual) {

				$endDate = $cFinancialYear[$eAccrual['financialYear']['id']]['endDate'] ?? NULL;

				if($endDate !== NULL and $endDate <= $endFinding) {
					$endClosing = max($endClosing ?? $endDate, $endDate);
				}

			}

			if($endClosing === NULL) {
				continue;
			}

			$payments = [];

			foreach($deductedByInvoicing[$invoicingId] as $paymentId => $share) {

				if($cPayment->offsetExists($paymentId) === FALSE) {
					continue;
				}

				$ePayment = $cPayment[$paymentId];
				$date = \preaccounting\FecPaymentLib::getPaymentDate($ePayment);
				$hash = $ePayment['accountingHash'];

				if($date <= $endClosing or ($hash !== NULL and isset($switching[$hash]) and $switching[$hash] < $finding['first'])) {
					continue;
				}

				$payments[] = ['id' => $paymentId, 'date' => $date, 'amount' => round($share['vat'] + $share['vatAsset'], 2)];

			}

			usort($payments, fn(array $a, array $b) => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);

			foreach($payments as $payment) {

				$take = round(min(max($payment['amount'], 0.0), $left), 2);

				if($take > 0.0) {
					$result[$invoicingId][$payment['id']] = $take;
					$left = round($left - $take, 2);
				}

			}

		}

		return $result;

	}

	/**
	 * getAccruedByInvoicing() pour une facture : la part de chaque règlement au 44586.
	 *
	 * @param array<int, array{vat: float, vatAsset: float}> $deducted Les parts de getDeducted()
	 * @return array<int, float>
	 */
	public static function getAccrued(\structure\Structure $eStructure, \invoicing\Invoicing $eInvoicing, array $deducted): array {
		return self::getAccruedByInvoicing($eStructure, [$eInvoicing['id'] => $deducted])[$eInvoicing['id']] ?? [];
	}

	/**
	 * La règle de getDeducted() sur une facture déjà lue.
	 *
	 * @param array<int, float> $gapSettled L'écart soldé sous l'identifiant de son règlement (getGapSettled())
	 * @param array<int, true> $countedBefore Les règlements comptés avant la trace (getCountedBeforeTrace())
	 * @return array<int, array{vat: float, vatAsset: float}>
	 */
	private static function computeDeducted(\invoicing\Invoicing $eInvoicing, \Collection $cDeclarationPurchase, \Collection $cPayment, array $gapSettled, array $countedBefore): array {

		$to = NULL;
		$deducted = ['vat' => 0.0, 'vatAsset' => 0.0];

		foreach($cDeclarationPurchase as $eDeclarationPurchase) {

			$to = max($to ?? $eDeclarationPurchase['declaration']['to'], $eDeclarationPurchase['declaration']['to']);
			$deducted['vat'] += (float)$eDeclarationPurchase['vat'];
			$deducted['vatAsset'] += (float)$eDeclarationPurchase['vatAsset'];

		}

		// Le sens de la pièce : un avoir a tracé une taxe négative
		$direction = ($deducted['vat'] + $deducted['vatAsset'] < 0.0) ? -1 : 1;
		$deducted = array_map(fn(float $amount) => round($direction * $amount, 2), $deducted);

		$paymentsBefore = [];
		$paymentsAfter = [];

		foreach($cPayment as $ePayment) {

			$payment = [
				'id' => $ePayment['id'],
				'date' => \preaccounting\FecPaymentLib::getPaymentDate($ePayment),
				'amount' => round(abs((float)$ePayment['amountIncludingVat']) + ($gapSettled[$ePayment['id']] ?? 0.0), 2),
			];

			// Daté après la période, un règlement qu'une déclaration déposée avant la trace a compté n'était plus dû pour la
			// trace, ni son écart (getPaidAfter()) : il n'en solde rien. Daté dans la période, la trace le savait réglé
			if($payment['date'] > $to and isset($countedBefore[$ePayment['id']])) {
				$payment['amount'] = 0.0;
			}

			if($payment['date'] > $to) {
				$paymentsAfter[] = $payment;
			} else {
				$paymentsBefore[] = $payment;
			}

		}

		$covered = self::getCovered($eInvoicing, $cDeclarationPurchase, array_merge($paymentsBefore, $paymentsAfter), array_sum($gapSettled), $direction);

		$shares = [];
		$left = $deducted;

		$total = abs(self::getDueTotal($eInvoicing));
		$full = self::getTaken($eInvoicing, self::getRight($eInvoicing, withSupplier: FALSE)['dates'], $to, 1.0);

		// Les règlements de la période que le compte n'a pas vus : les plus récents d'abord
		if($covered['vat'] !== 0.0 or $covered['vatAsset'] !== 0.0) {

			usort($paymentsBefore, fn(array $a, array $b) => $b['id'] <=> $a['id']);

			foreach($paymentsBefore as $payment) {

				foreach(['vat', 'vatAsset'] as $property) {

					$room = ($total > 0.0) ? round($direction * $full[$property] * $payment['amount'] / $total, 2) : 0.0;
					$share = self::takeTowards($room, $covered[$property], $left[$property]);

					$covered[$property] = round($covered[$property] - $share, 2);
					$left[$property] = round($left[$property] - $share, 2);
					$shares[$payment['id']][$property] = $share;

				}

			}

			$shares = array_filter($shares, fn(array $share) => $share['vat'] !== 0.0 or $share['vatAsset'] !== 0.0);

		}

		usort($paymentsAfter, fn(array $a, array $b) => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);

		$isSettled = (round(self::getUnpaid($eInvoicing) - ((float)$eInvoicing['netPriceIncludingVat'] - self::getDueTotal($eInvoicing)) - array_sum($gapSettled), 2) <= 0.0);

		if($paymentsAfter !== []) {

			$base = $left;

			$lastId = $paymentsAfter[array_key_last($paymentsAfter)]['id'];

			foreach($paymentsAfter as $payment) {

				// La part d'un règlement partiel est la taxe qu'il porte, au prorata de son montant comme l'export la lui fait
				// porter, puis coupée comme la trace (splitVat()) : une part prise sur la trace au prorata de ce qui restait dû
				// arrondirait autrement, et le centime que l'export n'a pas pu porter manquerait au dernier règlement
				$totalCents = ($total > 0.0) ? (int)round(abs($full['vat'] + $full['vatAsset']) * $payment['amount'] / $total * 100) : 0;
				$prorata = array_combine(['vat', 'vatAsset'], array_map(fn(int $cents) => $cents / 100, self::splitVat($totalCents, $base['vat'], $base['vatAsset'])));

				foreach(['vat', 'vatAsset'] as $property) {

					if($isSettled and $payment['id'] === $lastId) {
						$share = $left[$property];
					} else {
						$share = $prorata[$property];
					}

					$share = self::takeTowards($share, $left[$property]);
					$left[$property] = round($left[$property] - $share, 2);
					$shares[$payment['id']][$property] = $share;

				}

			}

		} else if($isSettled and $shares !== []) {

			// Soldée par des règlements de la période seuls : le dernier qui solde prend le reste au centime
			$lastId = array_key_first($shares);

			foreach(['vat', 'vatAsset'] as $property) {
				$shares[$lastId][$property] = round($shares[$lastId][$property] + $left[$property], 2);
			}

		}

		return $shares;

	}

	/**
	 * Ce qui reste au 44585 de chaque facture reçue au dernier jour de l'exercice, positif pour un avoir comme pour une
	 * facture, le sens venant de la pièce : 44566 sous `vat`, 44562 sous `vatAsset`. La déclaration a déduit la taxe avant le règlement (CGI, art. 271, I, 2 et 3 ; CGI,
	 * art. 269, 2, a), et la clôture qui constate la dette de la facture la solde par ce reste plutôt que de la poser à
	 * payer une seconde fois (`financialYear\ClosingAccrualLib::getUnsettledInvoicings()`).
	 *
	 * Une trace ne compte que si sa constatation est passée dans l'exercice : écrite (`hash`), d'une déclaration finie au
	 * plus tard le dernier jour, et ses lignes dans l'exercice, une déclaration déposée après la clôture écrivant la
	 * sienne dans l'exercice suivant (writeFinding()). Le reste est la taxe de ces traces moins ce que les règlements
	 * datés au plus tard du dernier jour en ont soldé, part par part comme l'export la leur fait solder (getDeducted()).
	 * Il ne descend jamais sous zéro : une part qu'un règlement aurait soldée au-delà ne vient pas d'une trace de
	 * l'exercice. Une facture sans trace comptée n'est pas rendue.
	 *
	 * Une trace dont des règlements ont tout basculé avant le dépôt n'a pas d'écriture (writeFinding()) et n'est donc pas
	 * lue. Elle n'aurait pas compté davantage avec la sienne : ce basculement suit le 44586 d'une clôture en trésorerie,
	 * la déclaration est déposée après cette clôture, et sa constatation se serait écrite dans l'exercice qui suit.
	 *
	 * Un avoir se lit comme une facture, que ses montants soient négatifs ou positifs : sa trace porte une taxe négative,
	 * le reste est rendu positif, et la clôture lui redonne le signe de ses comptes (`ClosingAccrualLib::getVatDeducted()`).
	 *
	 * Les requêtes ne dépendent pas du nombre de factures : les traces, puis les règlements, puis, pour les seules factures
	 * réglées au plus tard le dernier jour, les parts que ces règlements soldent (getDeductedByInvoicing()).
	 *
	 * `$cFinancialYearBefore` porte les exercices en trésorerie qui précèdent l'exercice sans interruption, dont la
	 * clôture propose les factures encore dues (`financialYear\ClosingAccrualLib::getCashYearsBefore()`) : une trace
	 * constatée dans l'un d'eux compte aussi. La clôture ne propose une telle facture que si l'ouverture a extourné la
	 * clôture qui l'avait constatée, ou si aucune ne l'a constatée (`financialYear\ClosingAccrualLib::applyPrevious()`) :
	 * dans les deux cas, rien ne solde plus le compte que la trace a crédité.
	 *
	 * @return array<int, array{vat: float, vatAsset: float}> Sous l'identifiant de chaque facture
	 */
	public static function getDeductedDueAt(\structure\Structure $eStructure, \Collection $cInvoicing, \financialYear\FinancialYear $eFinancialYear, \Collection $cFinancialYearBefore = new \Collection()): array {

		$eFinancialYear->expects(['id', 'endDate']);

		if($cInvoicing->empty()) {
			return [];
		}

		$cDeclarationPurchase = self::whereCountedAt(DeclarationPurchase::model()->select(['vat', 'vatAsset', 'vatAccrued', 'invoicing']), $cInvoicing, $eFinancialYear, $cFinancialYearBefore)
			->getCollection();

		if($cDeclarationPurchase->empty()) {
			return [];
		}

		$traced = [];

		foreach($cDeclarationPurchase as $eDeclarationPurchase) {

			$invoicingId = $eDeclarationPurchase['invoicing']['id'];

			// La part créditée au 44586 n'est pas au 44585 : elle se prend sur la taxe d'abord, sur l'immobilisation ensuite
			$accrued = (float)$eDeclarationPurchase['vatAccrued'];
			$accruedVat = (abs($accrued) <= abs((float)$eDeclarationPurchase['vat'])) ? $accrued : (float)$eDeclarationPurchase['vat'];

			$traced[$invoicingId] ??= ['vat' => 0.0, 'vatAsset' => 0.0];
			$traced[$invoicingId]['vat'] += (float)$eDeclarationPurchase['vat'] - $accruedVat;
			$traced[$invoicingId]['vatAsset'] += (float)$eDeclarationPurchase['vatAsset'] - ($accrued - $accruedVat);

		}

		// Base commune : les règlements se lisent à part, par les factures que les traces nomment
		$cPayment = \payment\Payment::model()
			->select(self::getPaymentSelection())
			->whereStructure($eStructure)
			->whereStatus(\payment\Payment::PAID)
			->whereInvoicing('IN', array_keys($traced))
			->getCollection();

		$paymentsBefore = [];

		foreach($cPayment as $ePayment) {

			if(\preaccounting\FecPaymentLib::getPaymentDate($ePayment) <= $eFinancialYear['endDate']) {
				$paymentsBefore[$ePayment['invoicing']['id']][$ePayment['id']] = TRUE;
			}

		}

		$sharesByInvoicing = self::getDeductedByInvoicing($eStructure, array_keys($paymentsBefore));

		$remaining = [];

		foreach($traced as $invoicingId => $deducted) {

			// Une trace créditée tout entière au 44586 n'a rien laissé au 44585
			if(round($deducted['vat'], 2) === 0.0 and round($deducted['vatAsset'], 2) === 0.0) {
				continue;
			}

			// Le sens de la pièce, comme getDeducted() : un avoir a tracé une taxe négative
			$direction = ($deducted['vat'] + $deducted['vatAsset'] < 0.0) ? -1 : 1;
			$left = array_map(fn(float $amount) => round($direction * $amount, 2), $deducted);

			foreach($sharesByInvoicing[$invoicingId] ?? [] as $paymentId => $share) {

				if(isset($paymentsBefore[$invoicingId][$paymentId]) === FALSE) {
					continue;
				}

				foreach(['vat', 'vatAsset'] as $property) {
					$left[$property] = round($left[$property] - $share[$property], 2);
				}

			}

			$remaining[$invoicingId] = array_map(fn(float $amount) => max(0.0, $amount), $left);

		}

		return $remaining;

	}

	/**
	 * La période de la déclaration qui a déduit la taxe de chaque facture, sous les conditions de getDeductedDueAt() :
	 * l'écran de clôture la nomme sous une facture tracée que la structure ne constate pas en dette
	 * (`financialYear\ClosingAccrualLib::getDeductedSignal()`). Une facture tracée par plusieurs déclarations prend la
	 * dernière, celle dont la période finit le plus tard. Une facture sans trace comptée n'est pas rendue.
	 *
	 * @return array<int, array{from: string, to: string}> Sous l'identifiant de chaque facture
	 */
	public static function getDeductedPeriods(\Collection $cInvoicing, \financialYear\FinancialYear $eFinancialYear, \Collection $cFinancialYearBefore = new \Collection()): array {

		$eFinancialYear->expects(['id', 'endDate']);

		if($cInvoicing->empty()) {
			return [];
		}

		$cDeclarationPurchase = self::whereCountedAt(DeclarationPurchase::model()->select(['invoicing', 'declaration' => ['from', 'to']]), $cInvoicing, $eFinancialYear, $cFinancialYearBefore)
			->getCollection();

		$periods = [];

		foreach($cDeclarationPurchase as $eDeclarationPurchase) {

			$invoicingId = $eDeclarationPurchase['invoicing']['id'];
			$eDeclaration = $eDeclarationPurchase['declaration'];

			if(isset($periods[$invoicingId]) === FALSE or $eDeclaration['to'] > $periods[$invoicingId]['to']) {
				$periods[$invoicingId] = ['from' => $eDeclaration['from'], 'to' => $eDeclaration['to']];
			}

		}

		return $periods;

	}

	/**
	 * Les traces que la clôture d'un exercice compte : écrites (`hash`), d'une déclaration finie au plus tard le dernier
	 * jour, et leur constatation dans l'exercice ou dans l'un des exercices donnés qui le précèdent (getDeductedDueAt()).
	 */
	private static function whereCountedAt(DeclarationPurchaseModel $mDeclarationPurchase, \Collection $cInvoicing, \financialYear\FinancialYear $eFinancialYear, \Collection $cFinancialYearBefore): DeclarationPurchaseModel {

		return $mDeclarationPurchase
			->whereInvoicing('IN', $cInvoicing)
			->whereDeclaration('IN', Declaration::model()->select('id')->whereTo('<=', $eFinancialYear['endDate'])->getSql())
			->whereHash('IN', \journal\Operation::model()->select('hash')->whereFinancialYear('IN', array_merge($cFinancialYearBefore->getIds(), [$eFinancialYear['id']]))->getSql());

	}

	/**
	 * Les règlements qu'une déclaration déposée avant chacune des traces de la facture avait comptés : la trace ne les a
	 * pas comptés dus (getPaidAfter()), et ils n'en reprennent rien. Le dépôt d'une déclaration rattache les lignes de taxe
	 * des règlements qu'elle compte, et une réouverture les y laisse. Une trace naît au dépôt de sa déclaration, et un
	 * redépôt la garde : son moment est le premier dépôt qui suit sa création, et celui de la déclaration du règlement est
	 * son premier dépôt, pris tous deux dans l'ordre de l'historique, que l'heure ne départage pas entre deux dépôts de la
	 * même seconde.
	 *
	 * Les factures se lisent toutes à la fois : chaque règlement se juge sur les traces de sa facture.
	 *
	 * @param \Collection $cDeclarationPurchaseByInvoicing Les traces, sous l'identifiant de leur facture
	 * @param \Collection $cPaymentByInvoicing Les règlements, sous l'identifiant de leur facture
	 * @return array<int, true> Sous l'identifiant de chaque règlement
	 */
	private static function getCountedBeforeTrace(\Collection $cDeclarationPurchaseByInvoicing, \Collection $cPaymentByInvoicing): array {

		// Les factures des règlements de chaque écriture : un virement rapproché de deux factures en porte deux
		$invoicingByHash = [];

		foreach($cPaymentByInvoicing as $invoicingId => $cPayment) {
			foreach($cPayment as $ePayment) {
				if($ePayment['accountingHash'] !== NULL) {
					$invoicingByHash[$ePayment['accountingHash']][$invoicingId] = TRUE;
				}
			}
		}

		if($invoicingByHash === []) {
			return [];
		}

		// La date de création de chaque trace, par facture puis sous l'identifiant de sa déclaration
		$createdAt = [];

		foreach($cDeclarationPurchaseByInvoicing as $invoicingId => $cDeclarationPurchase) {
			foreach($cDeclarationPurchase as $eDeclarationPurchase) {
				$createdAt[$invoicingId][$eDeclarationPurchase['declaration']['id']] = $eDeclarationPurchase['createdAt'];
			}
		}

		$countingByHash = [];

		foreach(\journal\Operation::model()
			->select(['hash', 'vatDeclaration'])
			->whereHash('IN', array_keys($invoicingByHash))
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%')
			->whereVatDeclaration('!=', NULL)
			->getCollection() as $eOperation) {

			foreach(array_keys($invoicingByHash[$eOperation['hash']]) as $invoicingId) {

				if(isset($createdAt[$invoicingId][$eOperation['vatDeclaration']['id']]) === FALSE) {
					$countingByHash[$invoicingId][$eOperation['hash']] = $eOperation['vatDeclaration']['id'];
				}

			}

		}

		if($countingByHash === []) {
			return [];
		}

		// Les factures tracées par chaque déclaration, avec la date de création de leur trace
		$tracedBy = [];

		foreach($createdAt as $invoicingId => $byDeclaration) {
			foreach($byDeclaration as $declarationId => $date) {
				$tracedBy[$declarationId][$invoicingId] = $date;
			}
		}

		// Le dépôt qui a fait naître chaque trace, et le premier dépôt de chaque déclaration de règlement
		$tracedAt = [];
		$declaredAt = [];

		foreach(DeclarationHistory::model()
			->select(['id', 'declaration', 'doneAt'])
			->whereDeclaration('IN', array_values(array_unique(array_merge(array_keys($tracedBy), ...array_map(array_values(...), array_values($countingByHash))))))
			->whereAction(DeclarationHistory::DECLARE)
			->sort(['id' => SORT_ASC])
			->getCollection() as $eDeclarationHistory) {

			$declarationId = $eDeclarationHistory['declaration']['id'];

			$declaredAt[$declarationId] ??= $eDeclarationHistory['id'];

			foreach($tracedBy[$declarationId] ?? [] as $invoicingId => $date) {

				if(isset($tracedAt[$invoicingId][$declarationId]) === FALSE and $eDeclarationHistory['doneAt'] >= $date) {
					$tracedAt[$invoicingId][$declarationId] = $eDeclarationHistory['id'];
				}

			}

		}

		$counted = [];

		foreach($cPaymentByInvoicing as $invoicingId => $cPayment) {

			foreach($cPayment as $ePayment) {

				$countingId = ($ePayment['accountingHash'] === NULL) ? NULL : ($countingByHash[$invoicingId][$ePayment['accountingHash']] ?? NULL);

				if($countingId === NULL or isset($declaredAt[$countingId]) === FALSE) {
					continue;
				}

				// Une trace dont le dépôt n'est pas encore inscrit vient après tout dépôt déjà fait
				$isCounted = array_all(array_keys($createdAt[$invoicingId] ?? []), fn(int $tracedId) => $declaredAt[$countingId] < ($tracedAt[$invoicingId][$tracedId] ?? PHP_INT_MAX));

				if($isCounted) {
					$counted[$ePayment['id']] = TRUE;
				}

			}

		}

		return $counted;

	}

	/**
	 * La part de chaque trace que les règlements du jour couvrent sans que le compte l'ait su : la trace, moins la même
	 * part refaite aujourd'hui par le calcul du compte (getTaken(), getRemainingRatio()), sur les dates du droit de la
	 * facture et la fin de la période de la trace. Rien ne change entre le compte et ce calcul que les règlements : la
	 * facture reçue ne se modifie pas, et la marque de son fournisseur, qui peut changer après le compte, n'est pas lue
	 * (getRight()). Un avoir prend sa part sur la facture qu'il cite (getCreditNoteCandidate()) : il n'a
	 * rien de couvert.
	 *
	 * Les règlements datés après la période comptent tous comme dus à sa fin. Le compte a pu en écarter un que la
	 * déclaration de sa date avait déjà déduit (getPaidAfter()) : sa part refaite est alors plus grande que la trace, et
	 * il n'en reste rien de couvert.
	 *
	 * @param list<array{id: int, date: string, amount: float}> $payments Les règlements de la facture, chacun pour ce qu'il solde
	 * @param float $gapSettled L'écart que l'export a soldé (getGapSettled())
	 * @param int $direction Le sens de la pièce (getDeducted()), qui oriente les parts
	 * @return array{vat: float, vatAsset: float} Dans le sens de la pièce, chaque part de son signe
	 */
	private static function getCovered(\invoicing\Invoicing $eInvoicing, \Collection $cDeclarationPurchase, array $payments, float $gapSettled, int $direction): array {

		$covered = ['vat' => 0.0, 'vatAsset' => 0.0];

		if(self::isReversed($eInvoicing)) {
			return $covered;
		}

		$dates = self::getRight($eInvoicing, withSupplier: FALSE)['dates'];

		foreach($cDeclarationPurchase as $eDeclarationPurchase) {

			$to = $eDeclarationPurchase['declaration']['to'];
			$paidAfter = array_sum(array_column(array_filter($payments, fn(array $payment) => $payment['date'] > $to), 'amount')) - $gapSettled;
			$part = self::getTaken($eInvoicing, $dates, $to, self::getRemainingRatio($eInvoicing, $paidAfter));

			// Une part refaite plus grande que la trace, dans le sens de la part tracée, ne laisse rien de couvert
			foreach(['vat', 'vatAsset'] as $property) {

				$traced = $direction * (float)$eDeclarationPurchase[$property];
				$gap = round($traced - $direction * $part[$property], 2);

				$covered[$property] = round($covered[$property] + (($traced < 0.0) ? min(0.0, $gap) : max(0.0, $gap)), 2);

			}

		}

		return $covered;

	}

	/**
	 * Une part prise vers son signe, au plus chacune des limites : rien quand une limite est de l'autre signe ou nulle. Une
	 * part déduite est prise sur la trace dans le sens de chacune de ses parts (getDeducted()).
	 */
	private static function takeTowards(float $wanted, float ...$limits): float {

		$sign = ($wanted < 0.0) ? -1 : 1;
		$amount = $sign * $wanted;

		foreach($limits as $limit) {
			$amount = min($amount, max(0.0, $sign * $limit));
		}

		return round($sign * $amount, 2);

	}

	/**
	 * Écrit au dépôt, en comptabilité complète tenue en trésorerie, la constatation de la taxe que la déclaration déduit
	 * avant le règlement : le 44566, ou le 44562 pour une immobilisation, au débit, le 44585 au crédit, facture par
	 * facture, à la date de la fin de la période. Le 44585 se solde au règlement, qui le débite à la place du 44566
	 * (`preaccounting\FecLib::generateFecData()`). Un avoir passe la même écriture en sens inverse. L'écriture prend sa
	 * place dans la déclaration, que le dépôt valide avec ses autres écritures (`DeclarationLib::deposit()`).
	 *
	 * La fin de la période dans un exercice clos date l'écriture du premier jour de l'exercice ouvert qui suit (décidé le
	 * 2026-11-23), et son libellé porte toujours la date de la fin de la période.
	 *
	 * Le règlement d'une facture qu'une déclaration précédente a déduite, et dont l'écriture débite encore la taxe au 44566
	 * ou au 44562, ne se reclasse qu'au dépôt de la déclaration qui le prend (writePayments()).
	 */
	public static function writeEntry(Declaration $eDeclaration): void {

		$eDeclaration->expects(['id', 'from', 'to']);

		// Relu en base : le dépôt d'un envoi accepté (DeclarationLib::declareTransmitted()) ne reçoit que la période
		$eFinancialYearDeclaration = \financialYear\FinancialYearLib::getById(
			Declaration::model()
				->select('financialYear')
				->whereId($eDeclaration['id'])
				->get()['financialYear']['id']
		);

		// Le livre des recettes ne tient pas de compte de tiers : la déclaration suivante écarte la part déduite (décidé le 2026-11-23)
		if($eFinancialYearDeclaration->isCashReceipts()) {
			return;
		}

		self::writeFinding($eDeclaration);
		self::writePayments($eDeclaration);

	}

	/**
	 * La constatation de la taxe que la déclaration déduit avant le règlement (writeEntry()), moins la part que des
	 * règlements ont déjà basculée au 44566 ou au 44562 avant le dépôt (getSwitchedBeforeFinding()). Une trace dont toute
	 * la part a basculé n'a pas d'écriture, et reçoit son `hash` comme les autres : un dépôt suivant ne la rejoue pas, et
	 * writePayments() la lit encore.
	 *
	 * La taxe qu'une écriture de clôture en trésorerie a posée au 44586 pour la facture est créditée au 44586 et non au
	 * 44585, dans la limite de cette part (getAccruedRoom()) : le débit du 44586 attendait la déduction, que la
	 * constatation fait. Le 44585 ne prend que le reste. La part créditée au 44586 se pose sur la trace (`vatAccrued`),
	 * que ses règlements lisent pour débiter le même compte (getAccruedByInvoicing()).
	 *
	 * Quand l'écriture de clôture se reprend encore, la constatation va au 44585, et le dépôt refait aussitôt la taxe de
	 * la facture dans l'écriture, comme la reprise la referait (`financialYear\ClosingAccrualLib::writeDeducted()`) : le
	 * débit du 44585 de l'écriture solde la constatation, sans attendre une reprise que rien n'impose avant le gel.
	 */
	private static function writeFinding(Declaration $eDeclaration): void {

		$cDeclarationPurchase = DeclarationPurchase::model()
			->select([
				'id', 'vat', 'vatAsset',
				'invoicing' => ['number', 'seller'],
			])
			->whereDeclaration($eDeclaration)
			->whereHash(NULL)
			->getCollection();

		if($cDeclarationPurchase->empty()) {
			return;
		}

		$eFinancialYear = self::getEntryFinancialYear($eDeclaration['to']);

		if($eFinancialYear->empty()) {
			return;
		}

		$date = max($eDeclaration['to'], $eFinancialYear['startDate']);
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$document = VatUi::getTranslations('document', ['from' => \util\DateUi::numeric($eDeclaration['from']), 'to' => \util\DateUi::numeric($eDeclaration['to'])]);

		$switched = self::getSwitchedBeforeFinding(\structure\Structure::getConnected(), $cDeclarationPurchase);
		$room = self::getAccruedRoom($eFinancialYear, $cDeclarationPurchase);

		$cOperation = new \Collection();
		$cDeclarationPurchaseAccrued = new \Collection();
		$invoicingIdsDeducted = [];

		foreach($cDeclarationPurchase as $eDeclarationPurchase) {

			$description = self::getEntryDescription($eDeclarationPurchase['invoicing']['number'], $eDeclaration['to']);

			$vat = round((float)$eDeclarationPurchase['vat'] - $switched[$eDeclarationPurchase['id']]['vat'], 2);
			$vatAsset = round((float)$eDeclarationPurchase['vatAsset'] - $switched[$eDeclarationPurchase['id']]['vatAsset'], 2);

			// Dans le signe de la trace : un avoir crédite le 44566 et débite le 44586
			$taken = round($vat + $vatAsset, 2);
			$accrued = round(($taken < 0.0 ? -1 : 1) * min(abs($taken), $room[$eDeclarationPurchase['id']]), 2);

			$lines = [
				\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => $vat,
				\account\AccountSetting::VAT_ASSET_CLASS => $vatAsset,
				\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => -$accrued,
				\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => -round($taken - $accrued, 2),
			];

			if($accrued !== 0.0) {
				$eDeclarationPurchase['vatAccrued'] = $accrued;
				$cDeclarationPurchaseAccrued[] = $eDeclarationPurchase;
			}

			if(round($taken - $accrued, 2) !== 0.0) {
				$invoicingIdsDeducted[] = $eDeclarationPurchase['invoicing']['id'];
			}

			foreach($lines as $class => $amount) {

				$operation = self::getEntryOperation($eFinancialYear, $class, $amount, $date, $hash, $description, $document, $eDeclarationPurchase['invoicing']['seller']);

				if($operation->notEmpty()) {
					$cOperation[] = $operation;
				}

			}

		}

		foreach($cOperation as $eOperation) {
			\journal\OperationLib::create($eOperation);
		}

		if($cOperation->notEmpty()) {
			\journal\OperationLib::attachLiquidationToVatDeclaration($cOperation, $eDeclaration);
		}

		// Écriture de masse sur les traces de la déclaration : un tableau de valeurs, pas un élément
		DeclarationPurchase::model()
			->whereId('IN', $cDeclarationPurchase->getIds())
			->update(['hash' => $hash]);

		foreach($cDeclarationPurchaseAccrued as $eDeclarationPurchase) {
			self::update($eDeclarationPurchase, ['vatAccrued']);
		}

		// Après les traces : la part constatée au 44585 se relit sur elles (getDeductedDueAt())
		$moved = \financialYear\ClosingAccrualLib::writeDeducted(\structure\Structure::getConnected(), $eFinancialYear, array_values(array_unique($invoicingIdsDeducted)));

		// Le dépôt a réécrit des lignes d'une écriture qu'aucun geste de l'écran de clôture n'a touchée
		if($moved !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_VAT_CERFA_CLOSING, $eDeclaration);
		}

	}

	/**
	 * La part de chaque trace que la constatation peut créditer au 44586, positive : ce que l'écriture de clôture d'un
	 * exercice en trésorerie a débité au 44586 pour la facture, moins ce que la clôture en a soldé au 44585
	 * (`financialYear\AccrualLib::getVatClosingByInvoicing()`) et ce que les traces précédentes de la facture y ont déjà crédité.
	 * Zéro sauf à deux conditions :
	 *  - l'écriture de clôture est figée, numérotée, rattachée à une déclaration ou d'un exercice clos : une écriture qui
	 *    se reprend encore se refait au 44585 sur la trace (`financialYear\ClosingAccrualLib::getCandidates()`), et un
	 *    crédit au 44586 resterait alors seul ;
	 *  - la constatation est dans l'exercice de la clôture, ou dans le suivant quand son ouverture ne contre-passe pas
	 *    l'écriture de clôture (`financialYear\OpeningLib::isReversing()`) : une extourne a déjà crédité le 44586, et la
	 *    constatation au 44585 se solde alors au règlement.
	 *
	 * @return array<int, float> Sous l'identifiant de chaque trace
	 */
	private static function getAccruedRoom(\financialYear\FinancialYear $eFinancialYear, \Collection $cDeclarationPurchase): array {

		$room = array_fill_keys($cDeclarationPurchase->getIds(), 0.0);

		$cFinancialYearClosing = new \Collection([$eFinancialYear]);
		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		if($eFinancialYearPrevious->notEmpty() and \financialYear\OpeningLib::isReversing($eFinancialYearPrevious, $eFinancialYear) === FALSE) {
			$cFinancialYearClosing[] = $eFinancialYearPrevious;
		}

		// Ce que les traces déjà constatées de chaque facture ont crédité au 44586
		$accruedBefore = [];

		foreach(DeclarationPurchase::model()
			->select(['invoicing', 'vatAccrued'])
			->whereInvoicing('IN', $cDeclarationPurchase->getColumnCollection('invoicing')->getIds())
			->whereId('NOT IN', $cDeclarationPurchase->getIds())
			->whereVatAccrued('!=', 0.0)
			->getCollection() as $eDeclarationPurchaseBefore) {

			$invoicingId = $eDeclarationPurchaseBefore['invoicing']['id'];
			$accruedBefore[$invoicingId] = round(($accruedBefore[$invoicingId] ?? 0.0) + abs((float)$eDeclarationPurchaseBefore['vatAccrued']), 2);

		}

		$closingByInvoicing = \financialYear\AccrualLib::getVatClosingByInvoicing($cDeclarationPurchase->getColumnCollection('invoicing'), $cFinancialYearClosing);
		$frozen = [];

		foreach($cDeclarationPurchase as $eDeclarationPurchase) {

			$eInvoicing = $eDeclarationPurchase['invoicing'];

			foreach($cFinancialYearClosing as $eFinancialYearClosing) {

				$closing = $closingByInvoicing[$eInvoicing['id']][$eFinancialYearClosing['id']] ?? ['vat' => 0.0, 'deducted' => 0.0];

				if($closing['vat'] === 0.0) {
					continue;
				}

				$frozen[$eFinancialYearClosing['id']] ??= self::isClosingFrozen($eFinancialYearClosing);

				if($frozen[$eFinancialYearClosing['id']]) {
					$room[$eDeclarationPurchase['id']] = round(max(0.0, $closing['vat'] - $closing['deducted'] - ($accruedBefore[$eInvoicing['id']] ?? 0.0)), 2);
					$accruedBefore[$eInvoicing['id']] = round(($accruedBefore[$eInvoicing['id']] ?? 0.0) + $room[$eDeclarationPurchase['id']], 2);
				}

				break;

			}

		}

		return $room;

	}

	/**
	 * L'écriture de clôture des dettes de l'exercice ne se reprend plus (`financialYear/page/index.p.php`, isValidated()).
	 *
	 * Ses lignes se lisent sous verrou, dans la transaction du dépôt : la clôture de l'exercice les numérote dans la sienne,
	 * et une lecture simple rendrait l'instantané d'avant sa validation. La constatation partirait alors au 44585, et
	 * writeDeducted(), qui relit les mêmes lignes sous verrou, les trouverait numérotées et laisserait leur 44586. Le verrou
	 * est celui que writeDeducted() prend ensuite, dans le même ordre, après celui des exercices ouverts, que le dépôt tient
	 * depuis son entrée (DeclarationLib::lockFinancialYears()).
	 */
	private static function isClosingFrozen(\financialYear\FinancialYear $eFinancialYear): bool {

		// Le statut et non isClosed() : un exercice clos n'accepte plus d'écriture, avec ou sans sa date de clôture
		if($eFinancialYear['status'] === \financialYear\FinancialYear::CLOSE) {
			return TRUE;
		}

		$hash = \financialYear\ReconciliationLib::getEntryHash(\financialYear\ReconciliationLib::getByCheck($eFinancialYear, \financialYear\ReconciliationLib::CHECK_ACCRUAL));

		if($hash === NULL) {
			return FALSE;
		}

		// Toutes les lignes et non les seules figées : le verrou porte sur l'écriture, que la clôture numérote d'un bloc
		return \journal\Operation::model()
			->select(['number', 'vatDeclaration'])
			->whereHash($hash)
			->option('for-update')
			->getCollection()
			->find(fn(\journal\Operation $eOperation) => ($eOperation['number'] !== NULL or $eOperation['vatDeclaration']->notEmpty()))
			->notEmpty();

	}

	/**
	 * La part de chaque trace que des règlements déjà au journal ont basculée, avant le dépôt, du 44586 où l'écriture de
	 * clôture d'un exercice en trésorerie a posé la taxe vers le 44566 ou le 44562, dans un exercice tenu à l'engagement
	 * (`preaccounting\FecLib::getVatAccruedLines()`). Cette taxe est déjà au compte déductible, et la déclaration ne la
	 * déduit qu'une fois (CGI, art. 271, I, 2 et 3) : la constatation ne la débite pas une seconde fois. La part se prend
	 * par montant, règlement par règlement, pour ce que chacun solde de la trace (getDeductedByInvoicing()), au plus ce
	 * que sa pièce a crédité au 44586 : le reste se constate, et le règlement suivant le solde au 44585.
	 *
	 * Seule une pièce qui porte le 44586 compte : en trésorerie, le règlement débite le 44566 sans passer par lui, et
	 * writePayments() le reclasse au dépôt de la déclaration qui le prend.
	 *
	 * @return array<int, array{vat: float, vatAsset: float}> Sous l'identifiant de chaque trace, dans le signe de la trace
	 */
	private static function getSwitchedBeforeFinding(\structure\Structure $eStructure, \Collection $cDeclarationPurchase): array {

		$switched = array_fill_keys($cDeclarationPurchase->getIds(), ['vat' => 0.0, 'vatAsset' => 0.0]);

		// Base commune : les règlements se lisent à part, par les factures que les traces nomment
		$cPayment = \payment\Payment::model()
			->select(['id', 'invoicing', 'accountingHash'])
			->whereStructure($eStructure)
			->whereStatus(\payment\Payment::PAID)
			->whereInvoicing('IN', $cDeclarationPurchase->getColumnCollection('invoicing')->getIds())
			->whereAccountingHash('!=', NULL)
			->getCollection();

		if($cPayment->empty()) {
			return $switched;
		}

		// Ce que chaque pièce a crédité au 44586, net de ce qu'elle y a débité : un avoir bascule dans l'autre sens
		$room = [];

		foreach(\journal\Operation::model()
			->select(['hash', 'amount', 'type'])
			->whereHash('IN', $cPayment->getColumn('accountingHash'))
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS.'%')
			->getCollection() as $eOperation) {

			$room[$eOperation['hash']] = round(($room[$eOperation['hash']] ?? 0.0) + match($eOperation['type']) {
				\journal\Operation::CREDIT => (float)$eOperation['amount'],
				\journal\Operation::DEBIT => -(float)$eOperation['amount'],
			}, 2);

		}

		$paymentsByInvoicing = [];

		foreach($cPayment as $ePayment) {
			if(isset($room[$ePayment['accountingHash']])) {
				$paymentsByInvoicing[$ePayment['invoicing']['id']][$ePayment['id']] = $ePayment['accountingHash'];
			}
		}

		if($paymentsByInvoicing === []) {
			return $switched;
		}

		$room = array_map(abs(...), $room);
		$sharesByInvoicing = self::getDeductedByInvoicing($eStructure, array_keys($paymentsByInvoicing));

		foreach($cDeclarationPurchase as $eDeclarationPurchase) {

			$invoicingId = $eDeclarationPurchase['invoicing']['id'];

			// Dans le sens de la pièce, comme getDeducted() : un avoir a tracé une taxe négative
			$direction = ((float)$eDeclarationPurchase['vat'] + (float)$eDeclarationPurchase['vatAsset'] < 0.0) ? -1 : 1;
			$left = ['vat' => $direction * (float)$eDeclarationPurchase['vat'], 'vatAsset' => $direction * (float)$eDeclarationPurchase['vatAsset']];

			foreach($paymentsByInvoicing[$invoicingId] ?? [] as $paymentId => $hash) {

				foreach(['vat', 'vatAsset'] as $property) {

					$share = round(max(0.0, min($sharesByInvoicing[$invoicingId][$paymentId][$property] ?? 0.0, $left[$property], $room[$hash])), 2);

					$left[$property] = round($left[$property] - $share, 2);
					$room[$hash] = round($room[$hash] - $share, 2);
					$switched[$eDeclarationPurchase['id']][$property] = round($switched[$eDeclarationPurchase['id']][$property] + $direction * $share, 2);

				}

			}

		}

		return $switched;

	}

	/**
	 * Les règlements que la déclaration prend, d'une facture dont une autre déclaration déposée a déduit la taxe avant le
	 * règlement, et dont l'écriture débite encore cette taxe au 44566 ou au 44562 : saisie à la main rapprochée de la
	 * facture, ou règlement importé avant le dépôt de la déclaration qui a déduit (décidé le 2026-11-23). La déclaration
	 * en a déjà retiré la part déduite de ses cases (getPaidDeducted()) ; une écriture par règlement, à sa date, la reporte
	 * du 44566 au 44585.
	 *
	 * L'écriture naît au dépôt et se rattache à la déclaration, comme l'écriture du règlement qu'elle corrige : les deux
	 * sont figées ensemble (journal\Operation::acceptWrite()), et aucune ne peut partir sans l'autre. Avant le dépôt, rien
	 * n'est écrit : la saisie supprimée ne laisse rien derrière elle.
	 */
	private static function writePayments(Declaration $eDeclaration): void {

		$hashes = \journal\Operation::model()
			->select('hash')
			->whereVatDeclaration($eDeclaration)
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%')
			->whereOperation('!=', NULL)
			->group('hash')
			->getColumn('hash');

		if($hashes === []) {
			return;
		}

		$eStructure = \structure\Structure::getConnected();

		$cPayment = \payment\Payment::model()
			->select(self::getPaymentSelection())
			->whereStructure($eStructure)
			->whereStatus(\payment\Payment::PAID)
			->whereAccountingHash('IN', $hashes)
			->whereInvoicing('!=', NULL)
			->getCollection();

		if($cPayment->empty()) {
			return;
		}

		$cDeclarationPurchase = DeclarationPurchase::model()
			->select([
				'invoicing' => ['number', 'seller'],
				'vat', 'vatAsset',
				'declaration' => ['from', 'to'],
			])
			->whereInvoicing('IN', $cPayment->getColumnCollection('invoicing')->getIds())
			->whereHash('!=', NULL)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'invoicing');

		$lines = self::getPaymentLines($cPayment->getColumn('accountingHash'));
		$deducted = [];
		$accrued = [];

		foreach($cPayment as $ePayment) {

			$invoicingId = $ePayment['invoicing']['id'];

			if($cDeclarationPurchase->offsetExists($invoicingId) === FALSE or self::isRerouted($ePayment['accountingHash'])) {
				continue;
			}

			$eDeclarationPurchase = $cDeclarationPurchase[$invoicingId];
			$deducted[$invoicingId] ??= self::getDeducted($eStructure, $eDeclarationPurchase['invoicing']);

			// Un règlement que le compte de la trace a vu n'en solde rien (getDeducted())
			if(array_key_exists($ePayment['id'], $deducted[$invoicingId]) === FALSE) {
				continue;
			}

			$accrued[$invoicingId] ??= self::getAccrued($eStructure, $eDeclarationPurchase['invoicing'], $deducted[$invoicingId]);

			self::writePayment($eDeclaration, $eDeclarationPurchase, $ePayment, self::getCounted($lines[$ePayment['accountingHash']], $deducted[$invoicingId][$ePayment['id']]), $accrued[$invoicingId][$ePayment['id']] ?? 0.0);

		}

	}

	/**
	 * L'écriture d'un règlement : D 44585, C 44566 et 44562 de la part que ses lignes de taxe font compter (getCounted()).
	 * La part que la constatation a créditée au 44586 se reporte au 44586 (getAccruedByInvoicing()), le reste au 44585.
	 * Rien quand aucune ne la porte : une saisie à la main sans ligne de taxe porte la taxe dans sa charge, et créditer le
	 * 44566 qu'elle n'a pas débité le rendrait créditeur. Le 44585 garde alors ce qu'aucune ligne ne porte. L'écriture qui
	 * le solde, D 44585 et C le compte de la charge, est donnée à l'utilisateur et {siteName} ne la passe pas (décidé le
	 * 2026-11-23) : les charges de la classe 6 sont enregistrées hors taxes récupérables (PCG, article 1221).
	 *
	 * Le libellé et la pièce sont ceux de la déclaration qui a déduit la taxe, l'écriture se rattache à celle qui prend le
	 * règlement. L'écriture est datée du règlement, sa survenance, et portée au premier jour de l'exercice ouvert quand le
	 * règlement tombe dans un exercice clos, « avec mention expresse de sa date de survenance » (PCG, article 1031-4) : le
	 * libellé dit la date du règlement, que l'écriture soit redatée ou non.
	 *
	 * @param list<array{account: string, vatRate: float, amount: float, date: string}> $counted
	 * @param float $accrued La part du règlement au 44586, positive dans le sens de la pièce
	 */
	private static function writePayment(Declaration $eDeclarationTaking, DeclarationPurchase $eDeclarationPurchase, \payment\Payment $ePayment, array $counted, float $accrued): void {

		if($counted === []) {
			return;
		}

		$eDeclaration = $eDeclarationPurchase['declaration'];

		// Un avoir a crédité sa taxe au remboursement : l'écriture va dans l'autre sens
		$sign = ((float)$eDeclarationPurchase['vat'] + (float)$eDeclarationPurchase['vatAsset'] < 0) ? -1 : 1;

		// Dans le sens de la pièce, chaque ligne de son signe (getDeducted())
		$share = ['vat' => 0.0, 'vatAsset' => 0.0];

		foreach($counted as $line) {
			$property = str_starts_with($line['account'], \account\AccountSetting::VAT_ASSET_CLASS) ? 'vatAsset' : 'vat';
			$share[$property] = round($share[$property] + $sign * $line['amount'], 2);
		}

		$paymentDate = \preaccounting\FecPaymentLib::getPaymentDate($ePayment);
		$eFinancialYear = self::getEntryFinancialYear($paymentDate);

		if($eFinancialYear->empty()) {
			return;
		}

		$eInvoicing = $eDeclarationPurchase['invoicing'];
		$date = max($paymentDate, $eFinancialYear['startDate']);
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$document = VatUi::getTranslations('document', ['from' => \util\DateUi::numeric($eDeclaration['from']), 'to' => \util\DateUi::numeric($eDeclaration['to'])]);
		$description = self::getEntryDescription($eInvoicing['number'], $eDeclaration['to'], $paymentDate);

		$total = round($share['vat'] + $share['vatAsset'], 2);
		$accrued = round(max(0.0, min($accrued, $total)), 2);

		$lines = [
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => $sign * $accrued,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => $sign * round($total - $accrued, 2),
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => -$sign * $share['vat'],
			\account\AccountSetting::VAT_ASSET_CLASS => -$sign * $share['vatAsset'],
		];

		$cOperation = new \Collection();

		foreach($lines as $class => $amount) {

			$eOperation = self::getEntryOperation($eFinancialYear, $class, $amount, $date, $hash, $description, $document, $eInvoicing['seller']);

			if($eOperation->notEmpty()) {
				\journal\OperationLib::create($eOperation);
				$cOperation[] = $eOperation;
			}

		}

		\journal\OperationLib::attachLiquidationToVatDeclaration($cOperation, $eDeclarationTaking);

	}

	/**
	 * Le libellé de la constatation, et celui du reclassement d'un règlement quand `$paymentDate` est donnée
	 * (writePayment()). Il tient dans la colonne description de l'écriture (varchar(255)) : le numéro de la facture vient
	 * du fournisseur, sans borne de longueur, et se coupe pour que le dépôt ne s'arrête pas sur lui.
	 */
	public static function getEntryDescription(?string $number, string $to, ?string $paymentDate = NULL): string {

		$code = ($paymentDate === NULL) ? 'purchase-right' : 'purchase-right-paid';
		$params = ['date' => \util\DateUi::numeric($to), 'paymentDate' => ($paymentDate === NULL) ? '' : \util\DateUi::numeric($paymentDate)];

		// La colonne du numéro accepte NULL : sans numéro, le libellé se lit sans le blanc qu'il aurait occupé
		if($number === NULL or $number === '') {
			return preg_replace('/ {2,}/', ' ', VatUi::getTranslations($code, ['number' => ''] + $params));
		}

		$room = 255 - mb_strlen(VatUi::getTranslations($code, ['number' => ''] + $params));

		if(mb_strlen($number) > $room) {
			$number = mb_substr($number, 0, $room - 1).'…';
		}

		return VatUi::getTranslations($code, ['number' => $number] + $params);

	}

	/**
	 * Une ligne de l'écriture, au débit pour un montant positif ; vide pour un montant nul. Une écriture de TVA sans taux
	 * ni écriture liée, comme celles de la liquidation : la déclaration ne la compte pas.
	 */
	private static function getEntryOperation(\financialYear\FinancialYear $eFinancialYear, string $class, float $amount, string $date, string $hash, string $description, string $document, \thirdParty\ThirdParty $eThirdParty): \journal\Operation {

		$amount = round($amount, 2);

		if($amount === 0.0) {
			return new \journal\Operation();
		}

		return new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'hash' => $hash,
			'date' => $date,
			'documentDate' => $date,
			'paymentDate' => NULL,
			'account' => \account\AccountLib::getOrCreateFromGeneric($class, $eFinancialYear),
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'thirdParty' => $eThirdParty,
			'description' => $description,
			'document' => $document,
			'type' => ($amount > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
			'amount' => abs($amount),
			'vatRule' => \journal\Operation::VAT_HC,
		]);

	}

	/** L'exercice ouvert qui porte la date, sinon le premier exercice ouvert qui la suit. */
	private static function getEntryFinancialYear(string $date): \financialYear\FinancialYear {

		$eFinancialYearNext = new \financialYear\FinancialYear();

		foreach(\financialYear\FinancialYearLib::getOpenFinancialYears() as $eFinancialYear) {

			if($eFinancialYear['startDate'] <= $date and $eFinancialYear['endDate'] >= $date) {
				return $eFinancialYear;
			}

			if($eFinancialYear['startDate'] > $date and ($eFinancialYearNext->empty() or $eFinancialYear['startDate'] < $eFinancialYearNext['startDate'])) {
				$eFinancialYearNext = $eFinancialYear;
			}

		}

		return $eFinancialYearNext;

	}

	/**
	 * La pièce d'un règlement qui a soldé la part déduite au 44585, ou au 44586 que la constatation a crédité
	 * (`preaccounting\FecLib::generateFecData()`, `preaccounting\FecLib::getVatAccruedLines()`). Le 44586 ne compte que
	 * dans un exercice en trésorerie : à l'engagement, le règlement y bascule la taxe que la clôture a constatée, sans rien
	 * solder de la part déduite.
	 */
	public static function isRerouted(string $hash): bool {

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'financialYear'])
			->whereHash($hash)
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS.'%'),
			)
			->getCollection();

		foreach($cOperation as $eOperation) {

			if(str_starts_with($eOperation['accountLabel'], \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS)) {
				return TRUE;
			}

			$eFinancialYear = \financialYear\FinancialYearLib::getAll()[$eOperation['financialYear']['id']] ?? new \financialYear\FinancialYear();

			if($eFinancialYear->notEmpty() and $eFinancialYear->isCashAccounting()) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * La taxe déjà déduite que portent encore au 44566 ou au 44562 les règlements que lit la recherche : ceux du livre des
	 * recettes, et ceux importés avant le dépôt de la déclaration qui l'a déduite. La déclaration qui les prend la retire,
	 * ligne de taxe par ligne de taxe (getCounted()) : la date de chaque ligne dit où elle compte, dans la période ou dans
	 * le rattrapage, et le bloc des écritures rattrapées ne la montre pas comme une déduction omise (VatLib::getCaughtUp()).
	 *
	 * @return list<array{account: string, vatRate: float, amount: float, date: string}>
	 */
	public static function getPaidDeducted(\structure\Structure $eStructure, \Search $search): array {

		$hashes = \journal\OperationLib::applySearch($search)
			->select('hash')
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%')
			->whereOperation('!=', NULL)
			->group('hash')
			->getColumn('hash');

		if($hashes === []) {
			return [];
		}

		$cPayment = \payment\Payment::model()
			->select(['id', 'invoicing', 'accountingHash'])
			->whereStructure($eStructure)
			->whereStatus(\payment\Payment::PAID)
			->whereAccountingHash('IN', $hashes)
			->whereInvoicing('!=', NULL)
			->getCollection();

		if($cPayment->empty()) {
			return [];
		}

		$invoicingIds = DeclarationPurchase::model()
			->select('invoicing')
			->whereInvoicing('IN', $cPayment->getColumnCollection('invoicing')->getIds())
			->getColumn('invoicing')
			->getIds();

		$lines = self::getPaymentLines($cPayment->getColumn('accountingHash'));

		$paid = [];
		$deducted = [];

		foreach($cPayment as $ePayment) {

			$invoicingId = $ePayment['invoicing']['id'];

			if(in_array($invoicingId, $invoicingIds, TRUE) === FALSE or self::isRerouted($ePayment['accountingHash'])) {
				continue;
			}

			$deducted[$invoicingId] ??= self::getDeducted($eStructure, $ePayment['invoicing']);

			// Un règlement que le compte de la trace a vu n'en solde rien (getDeducted())
			if(array_key_exists($ePayment['id'], $deducted[$invoicingId]) === FALSE) {
				continue;
			}

			array_push($paid, ...self::getCounted($lines[$ePayment['accountingHash']], $deducted[$invoicingId][$ePayment['id']]));

		}

		return $paid;

	}

	/**
	 * Les lignes de taxe au 4456 des pièces de règlement que les cases comptent, celles liées à leur base
	 * (VatLib::getForCheck()), par pièce, signées au débit en positif. Les pièces lues portent toutes une telle ligne : leur
	 * hash vient d'une recherche sur elles.
	 *
	 * @return array<string, list<array{account: string, vatRate: float, amount: float, date: string}>>
	 */
	private static function getPaymentLines(array $hashes): array {

		$cOperation = \journal\Operation::model()
			->select(['hash', 'date', 'accountNumber', 'amount', 'type', 'operation' => ['vatRate']])
			->whereHash('IN', $hashes)
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%')
			->whereOperation('!=', NULL)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$lines = [];

		foreach($cOperation as $eOperation) {

			$lines[$eOperation['hash']][] = [
				'account' => $eOperation['accountNumber'],
				'vatRate' => (float)$eOperation['operation']['vatRate'],
				'amount' => ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * (float)$eOperation['amount'],
				'date' => $eOperation['date'],
			];

		}

		return $lines;

	}

	/**
	 * La part déduite qu'une pièce de règlement fait compter aux cases, 44562 sous `vatAsset`, les autres 4456 sous `vat`.
	 * Une saisie à la main se passe de la trace : sa taxe peut valoir moins que la part, se porter sur l'autre des deux
	 * comptes, ou manquer, la taxe passant alors dans sa charge. La part de chaque compte s'impute d'abord sur les lignes du
	 * même compte, puis ce qui en reste sur celles de l'autre, sans jamais dépasser ce qu'elles portent : la taxe déjà
	 * déduite se retire là où l'écriture la fait compter, quel que soit le compte qui la porte. Ce qu'aucune ligne ne porte
	 * n'est compté nulle part et reste au 44585, que l'utilisateur solde par la charge (writePayment()).
	 *
	 * Ce que les lignes du même compte ne portent pas se compense entre les deux comptes avant d'aller sur les lignes de
	 * l'un ou de l'autre : une part négative, un taux dont les acomptes repris dépassent la taxe, réduit l'autre part
	 * quand le règlement porte toute sa taxe sur un seul compte, comme au livre des recettes.
	 *
	 * L'imputation de chaque compte se répartit entre ses lignes au prorata de leur taxe, la dernière prenant le reste.
	 *
	 * @param list<array{account: string, vatRate: float, amount: float, date: string}> $lines Les lignes d'une pièce (getPaymentLines())
	 * @param array{vat: float, vatAsset: float} $share La part du règlement, dans le sens de la pièce (getDeducted())
	 * @return list<array{account: string, vatRate: float, amount: float, date: string}> La part de chaque ligne, signée comme elle
	 */
	private static function getCounted(array $lines, array $share): array {

		$linesByProperty = ['vat' => [], 'vatAsset' => []];

		foreach($lines as $line) {
			$linesByProperty[str_starts_with($line['account'], \account\AccountSetting::VAT_ASSET_CLASS) ? 'vatAsset' : 'vat'][] = $line;
		}

		$totals = array_map(fn(array $linesProperty) => round(array_sum(array_column($linesProperty, 'amount')), 2), $linesByProperty);

		// Les lignes lues dans le sens de la pièce, comme la part : un compte peut porter une taxe de signe contraire
		$direction = ($totals['vat'] + $totals['vatAsset'] < 0.0) ? -1 : 1;
		$room = array_map(fn(float $total) => $direction * $total, $totals);
		$taken = ['vat' => 0.0, 'vatAsset' => 0.0];

		foreach(['vat', 'vatAsset'] as $property) {

			$taken[$property] = self::takeTowards($share[$property], $room[$property]);

			$share[$property] = round($share[$property] - $taken[$property], 2);
			$room[$property] = round($room[$property] - $taken[$property], 2);

		}

		// Ce qui reste des deux parts se compense avant d'aller sur l'un ou l'autre compte : une part négative que son
		// compte ne porte pas réduit celle de l'autre, que le règlement porte peut-être sur un seul compte
		$left = round($share['vat'] + $share['vatAsset'], 2);

		foreach(['vat', 'vatAsset'] as $property) {

			$amount = self::takeTowards($left, $room[$property]);

			$left = round($left - $amount, 2);
			$room[$property] = round($room[$property] - $amount, 2);
			$taken[$property] = round($taken[$property] + $amount, 2);

		}

		$counted = [];

		foreach($linesByProperty as $property => $linesProperty) {

			if($taken[$property] === 0.0) {
				continue;
			}

			$amount = $direction * $taken[$property];
			$left = $amount;

			foreach($linesProperty as $position => $line) {

				$part = ($position === array_key_last($linesProperty)) ? round($left, 2) : round($amount * $line['amount'] / $totals[$property], 2);
				$left -= $part;

				$counted[] = ['amount' => $part] + $line;

			}

		}

		return $counted;

	}

	/**
	 * Les parts qu'une déclaration a prises, lues sur ses traces, au format des candidates (getCandidates()).
	 *
	 * @return list<array>
	 */
	private static function getTracedParts(Declaration $eDeclaration): array {

		$cDeclarationPurchase = DeclarationPurchase::model()
			->select([
				'rightOrigin', 'rightDate', 'caughtUp', 'amountExcludingVat', 'vat', 'vatAsset',
				'invoicing' => \invoicing\Invoicing::getSelection(),
			])
			->whereDeclaration($eDeclaration)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$parts = [];

		foreach($cDeclarationPurchase as $eDeclarationPurchase) {

			$parts[] = [
				'eInvoicing' => $eDeclarationPurchase['invoicing'],
				'rightOrigin' => $eDeclarationPurchase['rightOrigin'],
				'caughtUp' => $eDeclarationPurchase['caughtUp'],
				'rightDate' => $eDeclarationPurchase['rightDate'],
				'amountExcludingVat' => (float)$eDeclarationPurchase['amountExcludingVat'],
				'vat' => (float)$eDeclarationPurchase['vat'],
				'vatAsset' => (float)$eDeclarationPurchase['vatAsset'],
			];

		}

		return $parts;

	}

	/**
	 * Ce que l'onglet Factures d'achat montre de la déduction avant le règlement sur la période `$from` à `$to`, en trésorerie
	 * assujettie : les factures, une ligne par ligne du formulaire, et les trois signaux. Une déclaration déposée lit ses
	 * traces, une déclaration encore ouverte ses traces puis ses candidates neuves, la même liste que ses cases
	 * (getOpenParts()) : une ligne tracée n'est pas modifiable. Les signaux ne bloquent rien et OTF n'écrit rien pour eux :
	 * ils disent ce que la structure corrige elle-même.
	 *
	 * Chaque ligne porte son groupe : 0703 (immobilisations, 44562), 0702 (autres biens, 44566), 0059 (déduction omise
	 * rattrapée), `payment` (laissée au règlement par l'utilisateur, par son cadre de facturation (isPostponedByFrame()), par
	 * son fournisseur (isPostponedBySupplier()) ou par RIGHT_FROM, la ligne portant alors sa raison
	 * POSTPONED_RIGHT_FROM sous `reason`), `lost` (délai de la déduction omise passé), `drafted` (comptée par la photo d'un
	 * autre brouillon, la ligne portant la raison COUNTED_BY_DRAFT, ce brouillon sous `eDeclarationDrafted` et, sous
	 * `caughtUp`, s'il la compte en déduction omise). Une facture qui porte les deux taxes a une ligne dans chacun des deux
	 * premiers groupes, sa base partagée au prorata. Un avoir dont la limite écarte une part de la taxe porte, sur sa
	 * dernière ligne, la raison CREDIT_NOTE_LIMITED, cette part sous `vatBeyondDeduction` et ce qu'en dit l'onglet sous
	 * `creditNoteLimit` (getCreditNoteLimit()) ; il a une ligne 0702 à zéro quand elle écarte tout. Une facture dont le
	 * droit est né dans la période et qu'une déclaration déposée d'une période suivante a rattrapée est aussi sous
	 * `drafted`, avec la raison COUNTED_BY_DEPOSIT. Une déclaration déposée lit ses traces, qui ne portent pas cette part.
	 *
	 * @return array{declared: bool, declaredAt: ?string, rows: list<array>, lostDeadline: ?string, similar: list<array>, twice: list<array>, charged: list<array>}
	 */
	public static function getForCheck(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Declaration $eDeclaration, string $from, string $to): array {

		$check = [
			'declared' => $eDeclaration->isDeclared(),
			'declaredAt' => $eDeclaration->isDeclared() ? $eDeclaration['declaredAt'] : NULL,
			'rows' => [],
			'lostDeadline' => NULL,
			'similar' => [],
			'twice' => [],
			'charged' => [],
		];

		if(self::isConcerned($eStructure, $eFinancialYear, $to) === FALSE) {
			return $check;
		}

		$deposit = $check['declared'] ? mb_substr($eDeclaration['declaredAt'], 0, 10) : \Clock::date();

		// Le délai de la déduction omise court jusqu'au 31 décembre de la deuxième année qui suit l'omission (CGI, annexe II,
		// art. 208) : la plus récente facture perdue est de l'année du dépôt moins trois (getCandidates()), son délai a pris
		// fin au 31 décembre de l'année du dépôt moins un
		$check['lostDeadline'] = ((int)mb_substr($deposit, 0, 4) - 1).'-12-31';

		$candidates = self::getCandidates($eStructure, $eDeclaration, $from, $to, $deposit);
		$taken = $check['declared'] ? self::getTracedParts($eDeclaration) : self::getOpenParts($eDeclaration, $candidates['taken']);
		$postponed = self::getPostponed($eStructure, $eDeclaration, $to, $deposit);

		$invoicingIds = array_map(fn(array $part) => $part['eInvoicing']['id'], array_merge($taken, $postponed));
		$tracedIds = ($invoicingIds === []) ? [] : DeclarationPurchase::model()
			->select('invoicing')
			->whereInvoicing('IN', $invoicingIds)
			->getColumn('invoicing')
			->getIds();

		$cDeclarationDeposited = self::getDeposited();

		foreach($taken as $part) {

			// Une facture déjà tracée garde ce qu'elle a fait prendre (attachDeclaration()) : la changer ne changerait rien
			$editable = (
				$check['declared'] === FALSE and
				in_array($part['eInvoicing']['id'], $tracedIds, TRUE) === FALSE and
				self::isReversed($part['eInvoicing']) === FALSE
			);

			if($part['caughtUp']) {

				$eDeclarationOmitted = $cDeclarationDeposited->find(fn($eDeclarationDeposited) => $eDeclarationDeposited['from'] <= $part['rightDate'] and $eDeclarationDeposited['to'] >= $part['rightDate'], limit: 1, default: new Declaration());

				$check['rows'][] = self::getCheckRow('0059', $part, round((float)$part['vat'] + (float)$part['vatAsset'], 2), (float)$part['amountExcludingVat'], FALSE) + [
					'eDeclarationOmitted' => $eDeclarationOmitted,
				];

				continue;

			}

			$vatTotal = round((float)$part['vat'] + (float)$part['vatAsset'], 2);
			$amountExcludingVatAsset = ($vatTotal === 0.0) ? 0.0 : round((float)$part['amountExcludingVat'] * (float)$part['vatAsset'] / $vatTotal, 2);

			// La part qu'écarte la limite d'un avoir se lit sur sa dernière ligne, une ligne à zéro quand elle écarte tout
			$vatBeyondDeduction = (float)($part['vatBeyondDeduction'] ?? 0.0);
			$limited = ($vatBeyondDeduction !== 0.0);

			if((float)$part['vatAsset'] !== 0.0) {
				$check['rows'][] = self::getCheckRow('0703', $part, (float)$part['vatAsset'], $amountExcludingVatAsset, $editable);
			}

			if((float)$part['vat'] !== 0.0 or ($limited and (float)$part['vatAsset'] === 0.0)) {
				$check['rows'][] = self::getCheckRow('0702', $part, (float)$part['vat'], round((float)$part['amountExcludingVat'] - $amountExcludingVatAsset, 2), $editable);
			}

			if($limited) {
				$last = array_key_last($check['rows']);
				$check['rows'][$last]['reason'] = self::CREDIT_NOTE_LIMITED;
				$check['rows'][$last]['vatBeyondDeduction'] = $vatBeyondDeduction;
				$check['rows'][$last]['creditNoteLimit'] = $part['creditNoteLimit'] ?? NULL;
			}

		}

		foreach($postponed as $part) {
			$check['rows'][] = self::getCheckRow('payment', $part, round((float)$part['vat'] + (float)$part['vatAsset'], 2), (float)$part['amountExcludingVat'], ($check['declared'] === FALSE and in_array($part['eInvoicing']['id'], $tracedIds, TRUE) === FALSE));
		}

		foreach($candidates['lost'] as $part) {
			$check['rows'][] = self::getCheckRow('lost', $part, round((float)$part['vat'] + (float)$part['vatAsset'], 2), (float)$part['amountExcludingVat'], FALSE);
		}

		// Laissée à son règlement par la borne et non par l'utilisateur, la facture dit pourquoi, et la bascule lui reste
		foreach($candidates['rightFrom'] as $part) {
			$check['rows'][] = self::getCheckRow('payment', $part, round((float)$part['vat'] + (float)$part['vatAsset'], 2), (float)$part['amountExcludingVat'], $check['declared'] === FALSE, self::POSTPONED_RIGHT_FROM);
		}

		// Comptée par la photo d'un autre brouillon, la facture dit lequel : la ligne part quand il est déposé, remis à zéro ou
		// réenregistré sans elle
		foreach($candidates['drafted'] as $part) {
			$check['rows'][] = self::getCheckRow('drafted', $part, round((float)$part['vat'] + (float)$part['vatAsset'], 2), (float)$part['amountExcludingVat'], FALSE, self::COUNTED_BY_DRAFT) + [
				'eDeclarationDrafted' => $part['eDeclarationDrafted'],
				'caughtUp' => $part['caughtUp'],
			];
		}

		// Rattrapée par une déclaration déposée d'une période suivante, la facture dit laquelle
		foreach(self::getCaughtUpLater($cDeclarationDeposited, $eDeclaration, $from, $to) as $part) {
			$check['rows'][] = self::getCheckRow('drafted', $part, round((float)$part['vat'] + (float)$part['vatAsset'], 2), (float)$part['amountExcludingVat'], FALSE, self::COUNTED_BY_DEPOSIT) + [
				'eDeclarationDrafted' => $part['eDeclarationDrafted'],
				'caughtUp' => TRUE,
			];
		}

		// Les signaux ne se lisent que si la structure a déjà fait déduire une facture avant son règlement, ou en fait déduire
		// une sur cette période
		if($check['declared'] === FALSE) {
			$check['similar'] = self::getSimilar($from, $to, $taken);
		}

		if(DeclarationPurchase::model()->exists()) {

			if($check['declared'] === FALSE) {
				$check['twice'] = self::getTwice($eStructure, $from, $to);
			}

			if($eFinancialYear->isCashReceipts() === FALSE) {
				$check['charged'] = self::getCharged($eStructure, $from, $to);
			}

		}

		return $check;

	}

	/**
	 * Ce que l'onglet Contrôle dit de l'onglet Factures d'achat (getForCheck()) : la TVA que la déclaration déduit avant le
	 * règlement (0703 et 0702) et le nombre de ces factures, la TVA qui ne peut plus être déduite (`lost`) et le nombre de
	 * ces factures, et le nombre de signaux. Un avoir entre dans la somme et pas dans le compte des factures, et une somme
	 * nulle ou négative ne se dit pas : il n'y a alors rien de déduit à annoncer. 0059 a sa phrase dans le tableau,
	 * `payment` ne change rien à cette déclaration et `drafted` est comptée par une autre. Rien quand il n'y a rien à dire.
	 *
	 * @return array{deducted: ?array{count: int, vat: float}, lost: ?array{count: int, vat: float}, signals: int}|array{}
	 */
	public static function getCheckSummary(array $purchaseCheck): array {

		$groups = [
			'deducted' => ['0703', '0702'],
			'lost' => ['lost'],
		];

		$summary = [
			'deducted' => NULL,
			'lost' => NULL,
			'signals' => count($purchaseCheck['similar']) + count($purchaseCheck['twice']) + count($purchaseCheck['charged']),
		];

		foreach($groups as $key => $groupsSummed) {

			$vat = 0.0;
			$invoicingIds = [];

			foreach($purchaseCheck['rows'] as $row) {

				if(in_array($row['group'], $groupsSummed, TRUE) === FALSE) {
					continue;
				}

				$vat += $row['vat'];

				if($row['eInvoicing']->isIncomingFlow() === FALSE) {
					$invoicingIds[$row['eInvoicing']['id']] = TRUE;
				}

			}

			$vat = round($vat, 2);

			if($vat > 0.0 and $invoicingIds !== []) {
				$summary[$key] = ['count' => count($invoicingIds), 'vat' => $vat];
			}

		}

		if($summary['deducted'] === NULL and $summary['lost'] === NULL and $summary['signals'] === 0) {
			return [];
		}

		return $summary;

	}

	/**
	 * Les factures dont le droit est né dans la période et qu'une déclaration déposée d'une période suivante a rattrapées
	 * (case 0059), sa trace lue comme getTracedParts() la lit, la déclaration sous `eDeclarationDrafted`.
	 *
	 * @return list<array>
	 */
	private static function getCaughtUpLater(\Collection $cDeclarationDeposited, Declaration $eDeclaration, string $from, string $to): array {

		$cDeclarationLater = $cDeclarationDeposited->find(fn(Declaration $eDeclarationDeposited) => $eDeclarationDeposited['from'] > $to and $eDeclarationDeposited->is($eDeclaration) === FALSE);

		if($cDeclarationLater->empty()) {
			return [];
		}

		$cDeclarationPurchase = DeclarationPurchase::model()
			->select([
				'declaration', 'rightOrigin', 'rightDate', 'amountExcludingVat', 'vat', 'vatAsset',
				'invoicing' => \invoicing\Invoicing::getSelection(),
			])
			->whereDeclaration('IN', $cDeclarationLater)
			->whereCaughtUp(TRUE)
			->whereRightDate('>=', $from)
			->whereRightDate('<=', $to)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$parts = [];

		foreach($cDeclarationPurchase as $eDeclarationPurchase) {

			$parts[] = [
				'eInvoicing' => $eDeclarationPurchase['invoicing'],
				'rightOrigin' => $eDeclarationPurchase['rightOrigin'],
				'rightDate' => $eDeclarationPurchase['rightDate'],
				'amountExcludingVat' => (float)$eDeclarationPurchase['amountExcludingVat'],
				'vat' => (float)$eDeclarationPurchase['vat'],
				'vatAsset' => (float)$eDeclarationPurchase['vatAsset'],
				'eDeclarationDrafted' => $cDeclarationLater->find(fn(Declaration $eDeclarationLater) => $eDeclarationLater->is($eDeclarationPurchase['declaration']), limit: 1),
			];

		}

		return $parts;

	}

	private static function getCheckRow(string $group, array $part, float $vat, float $amountExcludingVat, bool $editable, ?string $reason = NULL): array {

		return [
			'group' => $group,
			'reason' => $reason,
			'eInvoicing' => $part['eInvoicing'],
			'rightOrigin' => $part['rightOrigin'],
			'rightDate' => $part['rightDate'],
			'amountExcludingVat' => $amountExcludingVat,
			'vat' => $vat,
			'editable' => $editable,
			'supplierMarkable' => self::isSupplierMarkable($part['eInvoicing']),
		];

	}

	/**
	 * Les factures que l'utilisateur laisse à leur règlement, et dont la période aurait pu déduire la taxe : la part qu'elle
	 * aurait prise si l'utilisateur l'avait choisie, quand la facture est encore due à la fin de la période. Ce sont les factures
	 * que lit getCandidates(), réduites à celles que l'utilisateur a mises au règlement, que getCandidates() écarte. Un
	 * avoir n'a pas de choix : sa taxe suit la facture qu'il cite.
	 *
	 * @return list<array>
	 */
	private static function getPostponed(\structure\Structure $eStructure, Declaration $eDeclaration, string $to, string $deposit): array {

		$cInvoicing = \invoicing\InvoicingLib::whereAccountable(\invoicing\Invoicing::model())
			->select(\invoicing\Invoicing::getSelection())
			->whereDirection(\invoicing\Invoicing::IN)
			->whereStatus(\invoicing\Invoicing::SYNCHRONIZED)
			->wherePdpStatus('!=', NULL)
			->wherePdpStatus('!=', \invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY)
			->whereProfile('!=', \invoicing\Invoicing::DEPOSIT)
			->whereHasVat(TRUE)
			->where('vatDeductionChoice = '.\invoicing\Invoicing::model()->format(\invoicing\Invoicing::PAYMENT).' OR (vatDeductionChoice IS NULL AND vatDueDate IS NULL)')
			->where('paymentStatus IS NULL OR paymentStatus != '.\invoicing\Invoicing::model()->format(\invoicing\Invoicing::NEVER_PAID))
			->whereDate('>=', ((int)mb_substr($deposit, 0, 4) - 3).'-01-01')
			->where('DATE(createdAt) <= '.\invoicing\Invoicing::model()->format($deposit))
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		// Sans choix, seule reste une facture que son cadre ou son fournisseur laisse au paiement (isPostponedByFrame(),
		// isPostponedBySupplier())
		$cInvoicing = $cInvoicing->find(fn(\invoicing\Invoicing $eInvoicing) => (
			$eInvoicing['vatDeductionChoice'] === \invoicing\Invoicing::PAYMENT or
			self::isPostponedByFrame($eInvoicing) or
			self::isPostponedBySupplier($eInvoicing)
		));

		if($cInvoicing->empty()) {
			return [];
		}

		$traced = self::getTraced($cInvoicing->getIds(), $eDeclaration);
		$paidAfter = self::getPaidAfter($eStructure, $cInvoicing->getIds(), $to, $eDeclaration);

		$postponed = [];

		foreach($cInvoicing as $eInvoicing) {

			if($eInvoicing->isBuyer() === FALSE or isset($traced['other'][$eInvoicing['id']]) or self::isReversed($eInvoicing)) {
				continue;
			}

			$ratio = self::getRemainingRatio($eInvoicing, $paidAfter[$eInvoicing['id']] ?? 0.0);

			if($ratio === 0.0) {
				continue;
			}

			// Ce que la période prendrait si l'utilisateur la choisissait : une prestation laissée au règlement par la règle
			// garde ainsi sa ligne, et le retour à la règle reste proposé
			$eInvoicingPeriod = clone $eInvoicing;
			$eInvoicingPeriod['vatDeductionChoice'] = \invoicing\Invoicing::PERIOD;

			$part = self::getTaken($eInvoicing, self::getRight($eInvoicingPeriod)['dates'], $to, $ratio);

			if($part['rightDate'] === NULL or ($part['vat'] === 0.0 and $part['vatAsset'] === 0.0)) {
				continue;
			}

			$postponed[] = [
				'eInvoicing' => $eInvoicing,
				'rightOrigin' => ($eInvoicing['vatDeductionChoice'] === NULL) ? self::getRight($eInvoicing)['origin'] : DeclarationPurchase::USER,
				'caughtUp' => FALSE,
			] + $part;

		}

		return $postponed;

	}

	/**
	 * Les opérations bancaires de la période, écrites à la main et rapprochées d'aucune pièce, du même fournisseur et du même
	 * montant TTC qu'une facture que la déclaration déduit avant son règlement, et dont l'écriture porte une ligne de taxe :
	 * si c'est le même achat, sa taxe compte deux fois sur la période. `attachable` dit si le rapprochement de l'opération
	 * avec la facture peut s'ouvrir (`bank\Cashflow::acceptReconciliateAccounted()`).
	 *
	 * @return list<array{eCashflow: \bank\Cashflow, eInvoicing: \invoicing\Invoicing, date: string, attachable: bool}>
	 */
	private static function getSimilar(string $from, string $to, array $taken): array {

		$invoicingsByAmount = [];

		foreach($taken as $part) {

			if($part['caughtUp'] or self::isReversed($part['eInvoicing'])) {
				continue;
			}

			$amount = number_format(abs((float)$part['eInvoicing']['netPriceIncludingVat']), 2, '.', '');
			$invoicingsByAmount[$amount][] = $part['eInvoicing'];

		}

		if($invoicingsByAmount === []) {
			return [];
		}

		$mCashflow = \bank\Cashflow::model();

		$cCashflow = $mCashflow
			->select(\bank\Cashflow::getSelection())
			->whereStatus(\bank\Cashflow::ALLOCATED)
			->where('m1.date BETWEEN '.$mCashflow->format($from).' AND '.$mCashflow->format($to))
			->where('ABS(m1.amount) IN ('.implode(', ', array_map(fn(string $amount) => $mCashflow->format($amount), array_keys($invoicingsByAmount))).')')
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$cashflows = [];

		foreach($cCashflow as $eCashflow) {

			if($eCashflow['cReconciliation']->notEmpty() or $eCashflow['cOperationCashflow']->empty()) {
				continue;
			}

			$cashflows[] = [
				'eCashflow' => $eCashflow,
				'hashes' => array_values(array_unique($eCashflow['cOperationCashflow']->getColumn('hash'))),
			];

		}

		if($cashflows === []) {
			return [];
		}

		$hashes = array_merge(...array_column($cashflows, 'hashes'));
		$lines = self::getPaymentLines($hashes);

		$cOperation = \journal\Operation::model()
			->select(['hash', 'thirdParty'])
			->whereHash('IN', $hashes)
			->whereThirdParty('!=', NULL)
			->getCollection();

		$thirdPartiesByHash = [];

		foreach($cOperation as $eOperation) {
			$thirdPartiesByHash[$eOperation['hash']][] = $eOperation['thirdParty']['id'];
		}

		$similar = [];

		foreach($cashflows as ['eCashflow' => $eCashflow, 'hashes' => $hashesCashflow]) {

			$amount = number_format(abs((float)$eCashflow['amount']), 2, '.', '');
			$thirdPartyIds = [];
			$hasVat = FALSE;

			foreach($hashesCashflow as $hash) {
				$thirdPartyIds = array_merge($thirdPartyIds, $thirdPartiesByHash[$hash] ?? []);
				$hasVat = ($hasVat or isset($lines[$hash]));
			}

			if($hasVat === FALSE) {
				continue;
			}

			foreach($invoicingsByAmount[$amount] ?? [] as $eInvoicing) {

				if(in_array($eInvoicing['seller']['id'], $thirdPartyIds, TRUE)) {

					$similar[] = [
						'eCashflow' => $eCashflow,
						'eInvoicing' => $eInvoicing,
						'date' => $eCashflow['date'],
						'attachable' => $eCashflow->acceptReconciliateAccounted(),
					];

					break;

				}

			}

		}

		return $similar;

	}

	/**
	 * Les règlements rattachés pendant la période à une facture qu'une déclaration déposée a déduite avant le règlement, dont
	 * l'écriture porte une ligne de taxe qu'une autre déclaration, déposée avant le rattachement, a déjà comptée : celle-ci
	 * ne savait pas que la taxe était déjà déduite (getPaidDeducted()), et l'a déduite une seconde fois. La part déduite
	 * deux fois est celle que la ligne aurait fait retirer (getCounted()), à reverser sur la déclaration en cours.
	 *
	 * Le rattachement est daté par le rapprochement de l'opération, à défaut par la création du règlement. L'écriture
	 * proposée se date du rattachement, ou du premier jour de l'exercice ouvert qui suit quand l'exercice du rattachement
	 * est clos (décidé le 2026-11-23, comme writeEntry()).
	 *
	 * @return list<array>
	 */
	private static function getTwice(\structure\Structure $eStructure, string $from, string $to): array {

		$cPayment = \payment\Payment::model()
			->select(['id', 'invoicing', 'accountingHash', 'createdAt'])
			->whereStructure($eStructure)
			->whereStatus(\payment\Payment::PAID)
			->whereAccountingHash('!=', NULL)
			->whereInvoicing('!=', NULL)
			->getCollection();

		if($cPayment->empty()) {
			return [];
		}

		$cDeclarationPurchase = DeclarationPurchase::model()
			->select([
				'invoicing' => ['number', 'seller' => ['name']],
				'declaration' => ['from', 'to'],
			])
			->whereInvoicing('IN', $cPayment->getColumnCollection('invoicing')->getIds())
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'invoicing');

		if($cDeclarationPurchase->empty()) {
			return [];
		}

		// Les règlements sont en base commune, les rapprochements en base de structure : deux requêtes
		$cReconciliation = \bank\Reconciliation::model()
			->select(['payment', 'createdAt'])
			->wherePayment('IN', $cPayment->getIds())
			->getCollection();

		$attachedByPayment = [];

		foreach($cReconciliation as $eReconciliation) {
			$attachedByPayment[$eReconciliation['payment']['id']] = mb_substr($eReconciliation['createdAt'], 0, 10);
		}

		$twice = [];

		foreach($cPayment as $ePayment) {

			$invoicingId = $ePayment['invoicing']['id'];
			$attached = $attachedByPayment[$ePayment['id']] ?? mb_substr($ePayment['createdAt'], 0, 10);

			if(
				$cDeclarationPurchase->offsetExists($invoicingId) === FALSE or
				$attached < $from or $attached > $to or
				self::isRerouted($ePayment['accountingHash'])
			) {
				continue;
			}

			$eDeclarationPurchase = $cDeclarationPurchase[$invoicingId];

			$eOperation = \journal\Operation::model()
				->select(['vatDeclaration' => ['from', 'to', 'declaredAt']])
				->whereHash($ePayment['accountingHash'])
				->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%')
				->whereOperation('!=', NULL)
				->whereVatDeclaration('!=', NULL)
				->get();

			if($eOperation->empty()) {
				continue;
			}

			$eDeclarationCounting = $eOperation['vatDeclaration'];

			if(
				$eDeclarationCounting['declaredAt'] === NULL or
				$eDeclarationCounting->is($eDeclarationPurchase['declaration']) or
				mb_substr($eDeclarationCounting['declaredAt'], 0, 10) > $attached
			) {
				continue;
			}

			$share = self::getDeducted($eStructure, $ePayment['invoicing'])[$ePayment['id']] ?? NULL;

			if($share === NULL) {
				continue;
			}

			$counted = self::getCounted(self::getPaymentLines([$ePayment['accountingHash']])[$ePayment['accountingHash']] ?? [], $share);
			$amount = round(abs(array_sum(array_column($counted, 'amount'))), 2);

			if($amount === 0.0) {
				continue;
			}

			$twice[] = [
				'eInvoicing' => $eDeclarationPurchase['invoicing'],
				'eDeclarationDeducting' => $eDeclarationPurchase['declaration'],
				'eDeclarationCounting' => $eDeclarationCounting,
				'paymentDate' => $counted[0]['date'],
				'attached' => $attached,
				'amount' => $amount,
				'vatRate' => $counted[0]['vatRate'],
			] + self::getSignalEntryDate($attached);

		}

		return $twice;

	}

	/**
	 * Les règlements de la période, écrits à la main et rattachés à une facture qu'une déclaration déposée a déduite avant le
	 * règlement, dont l'écriture porte moins de taxe que la part déduite, ou aucune : ce qu'aucune ligne de taxe ne porte est
	 * passé dans la charge de la saisie et reste au 44585 (writePayment()). L'écriture proposée le retire de la charge,
	 * D 44585 / C le compte de charge de la saisie, à la date du règlement. Le signal tient tant que le 44585 ne porte pas,
	 * à partir de cette date, un débit de ce montant.
	 *
	 * @return list<array>
	 */
	private static function getCharged(\structure\Structure $eStructure, string $from, string $to): array {

		$invoicingIds = DeclarationPurchase::model()
			->select('invoicing')
			->getColumn('invoicing')
			->getIds();

		if($invoicingIds === []) {
			return [];
		}

		$selection = self::getPaymentSelection();
		$selection['invoicing'] = ['date', 'number'];

		$cPayment = \payment\Payment::model()
			->select($selection)
			->whereStructure($eStructure)
			->whereStatus(\payment\Payment::PAID)
			->whereAccountingHash('!=', NULL)
			->whereInvoicing('IN', $invoicingIds)
			->getCollection();

		$cDeclarationPurchase = DeclarationPurchase::model()
			->select(['invoicing', 'declaration' => ['from', 'to']])
			->whereInvoicing('IN', $invoicingIds)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'invoicing');

		$charged = [];

		foreach($cPayment as $ePayment) {

			$date = \preaccounting\FecPaymentLib::getPaymentDate($ePayment);

			if($date < $from or $date > $to or self::isRerouted($ePayment['accountingHash'])) {
				continue;
			}

			$share = self::getDeducted($eStructure, $ePayment['invoicing'])[$ePayment['id']] ?? NULL;

			if($share === NULL) {
				continue;
			}

			$counted = self::getCounted(self::getPaymentLines([$ePayment['accountingHash']])[$ePayment['accountingHash']] ?? [], $share);
			$amount = round($share['vat'] + $share['vatAsset'] - abs(array_sum(array_column($counted, 'amount'))), 2);

			if($amount <= 0.0) {
				continue;
			}

			$eOperationCharge = \journal\Operation::model()
				->select(['accountLabel', 'account' => ['class', 'description']])
				->whereHash($ePayment['accountingHash'])
				->whereType(\journal\Operation::DEBIT)
				->sort(['id' => SORT_ASC])
				->getCollection()
				->find(fn($eOperation) => \account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], [\account\AccountSetting::CHARGE_ACCOUNT_CLASS, \account\AccountSetting::ASSET_GENERAL_CLASS]), limit: 1, default: new \journal\Operation());

			if($eOperationCharge->empty()) {
				continue;
			}

			$isPassed = \journal\Operation::model()
				->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS.'%')
				->whereType(\journal\Operation::DEBIT)
				->whereAmount($amount)
				->whereDate('>=', $date)
				->whereHash('!=', $ePayment['accountingHash'])
				->exists();

			if($isPassed) {
				continue;
			}

			$charged[] = [
				'eInvoicing' => $ePayment['invoicing'],
				'eDeclarationDeducting' => $cDeclarationPurchase[$ePayment['invoicing']['id']]['declaration'],
				'eOperationCharge' => $eOperationCharge,
				'paymentDate' => $date,
				'amount' => $amount,
			] + self::getSignalEntryDate($date);

		}

		return $charged;

	}

	/**
	 * La date d'une écriture qu'un signal propose : la sienne, ou le premier jour de l'exercice ouvert qui suit quand son
	 * exercice est clos, avec l'année de l'exercice clos que le libellé cite.
	 *
	 * @return array{entryDate: string, closedYear: ?string}
	 */
	private static function getSignalEntryDate(string $date): array {

		$eFinancialYear = self::getEntryFinancialYear($date);

		if($eFinancialYear->notEmpty() and $eFinancialYear['startDate'] > $date) {
			return ['entryDate' => $eFinancialYear['startDate'], 'closedYear' => mb_substr($date, 0, 4)];
		}

		return ['entryDate' => $date, 'closedYear' => NULL];

	}

	/** Une facture tracée garde ce que sa déclaration a pris (attachDeclaration()) : un choix de l'utilisateur n'y change rien. */
	public static function isTraced(\invoicing\Invoicing $eInvoicing): bool {

		return DeclarationPurchase::model()
			->whereInvoicing($eInvoicing)
			->exists();

	}

	/**
	 * Les factures reçues de ce fournisseur que sa marque laisse au règlement (isPostponedBySupplier()), encore à régler,
	 * sans choix de l'utilisateur et sans trace : celles que le retrait de la marque ferait repasser à leur livraison.
	 * L'option pour les débits ne vaut que pour les opérations faites à compter du premier jour du mois qui suit
	 * (article 77 de l'annexe III au CGI, 2) : une facture déjà reçue reste au règlement, et la déduire à sa livraison
	 * devancerait l'exigibilité (article 271 du CGI, I, 2). Un avoir suit la facture qu'il cite, et une facture tracée garde
	 * ce que sa déclaration a pris (attachDeclaration()).
	 *
	 * La liste est plus large que celle que lit une déclaration (getCandidates()) : elle prend aussi l'acompte, la facture
	 * sans taxe et la facture qui attend sa synchronisation, et le choix posé sur celles-là n'a pas d'effet tant qu'elles
	 * le restent. Elle n'est pas bornée sur ces colonnes, que la synchronisation suivante réécrit
	 * (`invoicing\InvoicingLib::PROPERTIES_SYNCHRONIZED`) : une facture écartée ici et devenue lisible ensuite repasserait à sa livraison.
	 *
	 * Lues sous verrou, dans la transaction qui écrit leur choix (`thirdParty\ThirdPartyLib::update()`).
	 */
	public static function getPostponedBySupplier(\thirdParty\ThirdParty $eThirdParty): \Collection {

		return \invoicing\Invoicing::model()
			->select(\invoicing\Invoicing::getSelection())
			->whereSeller($eThirdParty)
			->whereDirection(\invoicing\Invoicing::IN)
			->whereVatDeductionChoice(NULL)
			->where('paymentStatus IS NULL OR paymentStatus != '.\invoicing\Invoicing::model()->format(\invoicing\Invoicing::NEVER_PAID))
			// Sans comptabilité, la base de la structure n'a pas la table des traces, et aucune déclaration n'a pu tracer
			->where('NOT '.new DeclarationPurchaseModel()->whereInvoicing(new \Sql('m1.id'))->existsSql(), if: \structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting'])
			->option('for-update')
			->getCollection(index: 'id')
			->find(fn(\invoicing\Invoicing $eInvoicing) => (
				$eInvoicing->isBuyer() and
				$eInvoicing->isPaid() === FALSE and
				self::isReversed($eInvoicing) === FALSE and
				self::isPostponedBySupplier($eInvoicing)
			));

	}

	/**
	 * La déclaration rouverte d'une période qui touche les dates, et qui compte des factures déduites avant leur règlement :
	 * ses traces sont faites pour sa période, et une fréquence changée la découperait (`financialYear\FinancialYear`, étape
	 * `reopened` de vatFrequency). Une trace ne naît qu'au dépôt : une déclaration qui en porte sans être déposée a été
	 * rouverte.
	 */
	public static function getReopenedBetween(string $from, string $to): Declaration {

		return Declaration::model()
			->select(['id', 'from', 'to'])
			->whereDeclaredAt(NULL)
			->whereFrom('<=', $to)
			->whereTo('>=', $from)
			->where(new DeclarationPurchaseModel()->whereDeclaration(new \Sql('m1.id'))->existsSql())
			->sort(['from' => SORT_ASC])
			->get();

	}

}
?>
