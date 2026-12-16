<?php
namespace selling;

/**
 * Les factures. Une facture de solde (profil final) regroupe des ventes livrées d'un même client :
 * c'est la liste 'sales' qui la définit, et Invoice::build() en contrôle la cohérence — ventes du
 * client, non déjà facturées, de même profil, de mêmes taxes, à un statut facturable. Une facture
 * d'acompte (profil deposit) ne regroupe rien : elle s'adosse à un règlement encaissé d'avance sur
 * une vente, d'où sa route de création à part.
 *
 * Une facture n'est pas un document qu'on modifie mais un état qu'on fait avancer : brouillon, puis
 * confirmée — ce qui déclenche la génération du PDF —, puis générée, et annulable ensuite. Seul le
 * commentaire reste modifiable (InvoiceLib::getPropertiesUpdate()) ; le reste se refait en
 * régénérant.
 *
 * La facturation électronique reste hors de cette ressource : elle vit dans la base de la structure,
 * dépend d'un partenaire externe, et sa lecture web déclenche une synchronisation — un effet qu'une
 * route GET n'a pas à produire. Le champ 'invoicing' n'est donc pas exposé.
 */
class Invoice_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'sales';

	// Un groupe lit sans écrire les ventes et la caisse : l'inscription à une formation écrit seule la vente de la place (`ApiData::validateCommunityWrite()`)
	const COMMUNITY_WRITE = FALSE;

	public function __construct() {

		$this->list(
			'invoiceList',
			[
				'?customer' => Invoice::getValidator('customer'),
				'?profile' => Invoice::getValidator('profile'),
				'?status' => Invoice::getValidator('status'),
				'?paymentStatus' => Invoice::getValidator('paymentStatus'),
				'?dateFrom' => new \FilterValidator('date'),
				'?dateTo' => new \FilterValidator('date'),
			]
		);

		/**
		 * Facturer des ventes livrées. Le client est désigné par 'customer' et chargé avant la
		 * construction, comme saleItem désigne sa vente : les ventes proposées sont cherchées chez lui
		 * (SaleLib::getAcceptedForInvoice(), appelée par 'sales.prepare').
		 *
		 * Les deux contrôles que le web pose avant d'ouvrir le formulaire sont rejoués ici : une facture
		 * exige des mentions légales complètes côté structure, et un client facturable côté destinataire.
		 *
		 * 'dueDate' n'est nullable que sur un avoir : 'dueDate.check' l'exige dès que les ventes totalisent
		 * un montant positif, c'est-à-dire dans le cas courant.
		 */
		$this->create('invoice');

		/**
		 * Facturer un acompte déjà encaissé. Le geste part du règlement, pas de la vente : c'est lui qui
		 * porte le montant facturé, et PaymentTransactionLib::associateDepositInvoice() l'y rattache.
		 * La vente est sécurisée dans la foulée (SaleLib::secure()), ce qui interdit d'en modifier les
		 * lignes après coup.
		 */
		$this->create('invoice/deposit');

		$this->read('invoice/{id}');

		// Seul le commentaire : une facture émise ne se réécrit pas, elle se régénère.
		$this->update('invoice/{id}');

		// Un brouillon seulement (Invoice::acceptDelete()) : une facture générée porte un numéro, qui
		// ne se libère pas.
		$this->delete('invoice/{id}');

		/**
		 * Confirmer, c'est demander le document : InvoiceLib::update() pose la génération en attente
		 * (WAITING), comme le geste de l'écran. Le numéro et le PDF viennent au passage suivant de la
		 * tâche de génération (selling/page/cron/invoice.p.php) : la réponse rend une facture confirmée
		 * dont le document n'existe pas encore, et c'est 'generation' qui dit quand il existe.
		 */
		$this->requestPatch('invoice/{id}/confirm', [], function(\ApiData $data) {

			if($data->e->acceptStatusConfirmed() === FALSE) {
				throw new \ApiException('Can not confirm this invoice', 'accept_status_confirmed', 412);
			}

			$fw = new \FailWatch();

			InvoiceLib::updateStatus($data->e, Invoice::CONFIRMED);

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Annuler une facture générée. Elle garde son numéro et reste lisible : c'est une annulation
		 * comptable, pas une suppression.
		 */
		$this->requestPatch('invoice/{id}/cancel', [], function(\ApiData $data) {

			if($data->e->acceptStatusCanceled() === FALSE) {
				throw new \ApiException('Can not cancel this invoice', 'accept_status_canceled', 412);
			}

			$fw = new \FailWatch();

			InvoiceLib::updateStatus($data->e, Invoice::CANCELED);

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Refaire le document sans refaire la facture : les ventes ne bougent pas, seuls l'échéance et
		 * les textes libres sont reconstruits. Le contrôle d'intégrité du web est repris tel quel — si
		 * les ventes facturées ne se retrouvent plus toutes, on ne régénère pas un document amputé.
		 */
		$this->requestPatch('invoice/{id}/regenerate', [], function(\ApiData $data) {

			if($data->e->acceptRegenerate() === FALSE) {
				throw new \ApiException('Can not regenerate this invoice', 'accept_regenerate', 412);
			}

			$fw = new \FailWatch();

			$properties = ['dueDate', 'paymentCondition', 'header', 'footer'];

			$data->e->build($properties, $this->convertProperties($data, $properties, new \PropertyList('update', 'api')), new \PropertyList('update', 'api'));

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			InvoiceLib::update($data->e, $properties);

			SaleLib::fillForInvoice($data->e);

			if($data->e['cSale']->count() !== count($data->e['sales'])) {
				throw new \ApiException('Sale inconsistency', 'sale_inconsistency', 409);
			}

			InvoiceLib::regenerate($data->e);

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Envoyer la facture au client. Un seul envoi : Invoice::acceptSendEmail() exige emailedAt vide,
		 * et l'envoi ferme la facture (InvoiceLib::close()). Une facture déjà fermée par son envoi sur la
		 * plateforme agréée part encore, un acompte fermé par sa facture finale non. Pour renvoyer, il faut régénérer.
		 */
		$this->requestPatch('invoice/{id}/send', [], function(\ApiData $data) {

			if($data->e->acceptSendEmail() === FALSE) {
				throw new \ApiException('Can not send this invoice', 'accept_send_email', 412);
			}

			$fw = new \FailWatch();

			PdfLib::sendEmailByInvoice($data->eStructure, $data->e);

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Relancer un impayé : la première relance dès le lendemain de l'échéance, puis la deuxième si la
		 * structure la permet (invoiceSecondReminderDays). Les gardes sont celles de l'écran : acceptReminder(), et
		 * InvoiceLib::isFinalCovered(), que InvoiceLib::reminder() pose aussi, pour la finale d'un abonnement que ses
		 * avoirs couvrent.
		 */
		$this->requestPatch('invoice/{id}/remind', [], function(\ApiData $data) {

			if(
				$data->e->acceptReminder() === FALSE or
				InvoiceLib::isFinalCovered($data->e)
			) {
				throw new \ApiException('Can not remind this invoice', 'accept_reminder', 412);
			}

			$fw = new \FailWatch();

			InvoiceLib::reminder($data->eStructure, $data->e);

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Les règlements d'une facture, remplacés en bloc, exactement comme ceux d'une vente : les libs
		 * de règlement travaillent indifféremment sur l'une ou l'autre. Les gardes sont celles de l'écran,
		 * la finale soldée d'un abonnement comprise (`Invoice::acceptUpdatePaymentUnsettled()`).
		 */
		$this->requestPatch('invoice/{id}/payments', [], function(\ApiData $data) {

			if(
				$data->e->acceptUpdatePayment() === FALSE or
				$data->e->acceptUpdatePaymentUnsettled() === FALSE
			) {
				throw new \ApiException('Can not update payments of this invoice', 'accept_update_payment', 412);
			}

			$state = \payment\PaymentTransactionLib::getState($data->e);

			$fw = new \FailWatch();

			$cPayment = \payment\PaymentTransactionLib::prepare($data->e, $data->body, 'api');

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			\payment\PaymentTransactionLib::replaceCollection($data->e, $cPayment, ['externalId'], $state);

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			\payment\LinkLib::deleteOverpaidByElement($data->e);

			$data->pushObject(NULL, $this->getById($data));

		});

		$this->requestPatch('invoice/{id}/neverPaid', [], function(\ApiData $data) {

			if(
				$data->e->acceptNeverPaid() === FALSE or
				$data->e->acceptUpdatePaymentUnsettled() === FALSE
			) {
				throw new \ApiException('Can not mark this invoice as never paid', 'accept_never_paid', 412);
			}

			$fw = new \FailWatch();

			\payment\PaymentTransactionLib::updateNeverPaid($data->e);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Le PDF de la facture, comme la page /facture/{id}/telecharger le rend : un brouillon n'a pas de
		 * document enregistré, il se construit à la volée.
		 */
		$this->requestGet('invoice/{id}/download', [], function(\ApiData $data) {

			if($data->e['status'] === Invoice::DRAFT) {
				$content = InvoiceLib::build($data->e);
			} else if($data->e->acceptDownload()) {
				$content = PdfLib::getContentByInvoice($data->e);
			} else {
				throw new \ApiException('This invoice has no document', 'no_document', 412);
			}

			$data->pushPdf($content, new PdfUi()->getFilename(Pdf::INVOICE, $data->eStructure, $data->e));

		});

		/**
		 * Les ventes facturées sortent comme la liste d'ids qu'elles sont dans le modèle : elles se
		 * lisent une à une par la ressource des ventes, qui les décrit bien mieux qu'un tableau imbriqué.
		 * Les acomptes déjà déduits suivent la même règle.
		 *
		 * Les règlements et l'historique n'accompagnent qu'une facture désignée, jamais la liste.
		 */
		$this->element(
			'selling\Invoice',
			fn(\ApiData $data) => [
				'id', 'number', 'document', 'customer', 'profile', 'status', 'generation',
				'date', 'dueDate', 'paymentCondition', 'header', 'footer',
				'taxes', 'hasVat', 'vat', 'vatByRate',
				'priceExcludingVat', 'priceIncludingVat', 'netPriceIncludingVat',
				'mentionAutoliquidation', 'mentionArticle293', 'mentionArticle262', 'mentionArticle259', 'mentionCashChargeability', 'mentionDebitsOption',
				'nature', 'organic', 'conversion',
				'paymentStatus', 'paymentAmount', 'paymentDepositAmount', 'paidAt',
				'emailedAt', 'remindedAt', 'secondRemindedAt', 'closed', 'comment',
				'sales', 'deposits',
				'depositOf', 'depositSale', 'depositPayment',
				...($this->isList($data) ? [] : ['events', 'payments'])
			],
			[
				'events' => fn(\ApiData $data, Invoice $e) => $data->exportCollection($e['cHistory']),
				'payments' => fn(\ApiData $data, Invoice $e) => Sale_0_1betaApi::getPayments($e['cPayment']),
			]
		);

	}

	/**
	 * Le test est ici et non dans la closure de element() : ApiDocLib::getObjectFields() lit le source
	 * de celle-ci et prend toute chaîne entre apostrophes pour un nom de champ, si bien que 'List' et
	 * 'requestRoute' finissaient publiés comme propriétés du schéma.
	 */
	private function isList(\ApiData $data): bool {

		return str_ends_with($data->routeInfo['requestRoute'], 'List');

	}

	/**
	 * getSelection() n'est empruntée que par getById() : l'historique et les règlements ne sont donc
	 * chargés que pour une facture désignée. cPayment est nécessaire et pas seulement utile —
	 * Invoice::acceptUpdatePayment() le lit.
	 */
	public function getSelection(\ModuleModel $m): array {

		return parent::getSelection($m) + [
			'cHistory' => HistoryLib::delegateByInvoice(),
			'cPayment' => \payment\PaymentTransactionLib::delegateByInvoice()
		];

	}

	public function getList(\ApiData $data): InvoiceModel {

		return $this->getNewModel($data)
			->whereCustomer(fn() => $data->get('customer'), if: $data->exists('customer'))
			->whereProfile(fn() => $data->get('profile'), if: $data->exists('profile'))
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'))
			->wherePaymentStatus(fn() => $data->get('paymentStatus'), if: $data->exists('paymentStatus'))
			->whereDate('>=', fn() => $data->get('dateFrom'), if: $data->exists('dateFrom'))
			->whereDate('<=', fn() => $data->get('dateTo'), if: $data->exists('dateTo'));

	}

	public function getNewModel(\ApiData $data): InvoiceModel {

		return new InvoiceModel()
			->whereStructure($data->eStructure);

	}

	/**
	 * Le client, et pour un acompte le règlement, sont chargés avant la construction : 'sales.prepare'
	 * cherche les ventes chez le client, et InvoiceLib::createDeposit() attend la vente et le règlement
	 * déjà posés. ModuleApi::load() appelle getNewElement() sans connaître le corps de la requête.
	 *
	 * Une facture se lit par qui vend et ne s'écrit que par qui gère la structure (`Invoice::canWrite()`), qui ne lit
	 * que la structure, posée par getNewElement(). `ModuleApi` jugerait la création après ce `load()` : elle se juge
	 * ici d'abord, comme la page refuse la facture avant d'en ouvrir le formulaire : la personne qui ne fait que
	 * vendre, que sert la caisse mobile, reçoit le refus de son droit plutôt que celui d'un corps qu'elle n'a pas à
	 * savoir écrire.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if($routeInfo['requestMethod'] !== 'POST') {
			return;
		}

		$this->validateGesture($data, $routeInfo);

		// Les mentions légales de la structure conditionnent toute facture, quel qu'en soit le profil
		if($data->eStructure->isLegalInfo() === FALSE) {
			throw new \ApiException('Structure legal information is incomplete', 'structure_not_legal', 412);
		}

		if($data->e['profile'] === Invoice::DEPOSIT) {
			$this->loadDeposit($data);
		} else {
			$this->loadFinal($data);
		}

		$this->validateCustomer($data->e['customer']);

	}

	private function loadFinal(\ApiData $data): void {

		if(array_key_exists('customer', $data->body) === FALSE) {
			throw new \ApiException('Missing customer', 'missing_customer', 400);
		}

		$eCustomer = new CustomerModel()
			->select(Customer::getSelection())
			->whereStructure($data->eStructure)
			->whereId($data->body['customer'])
			->get();

		if($eCustomer->empty()) {
			throw new \ApiException('Unknown customer', 'unknown_customer', 404);
		}

		if($eCustomer->acceptInvoice() === FALSE) {
			throw new \ApiException('Can not invoice this customer', 'accept_invoice', 412);
		}

		$data->e['customer'] = $eCustomer;

	}

	/** `payment` n'est pas une propriété de la facture : loadDeposit() la lit dans le corps d'un acompte à créer. */
	#[\Override]
	public function getPropertiesBody(\ApiData $data): array {

		if($data->e->exists() === FALSE and $data->e['profile'] === Invoice::DEPOSIT) {
			return ['payment'];
		}

		return [];

	}

	/**
	 * Un acompte se facture depuis le règlement qui l'a encaissé : la vente et le client en découlent,
	 * l'appelant n'a donc rien d'autre à désigner.
	 */
	private function loadDeposit(\ApiData $data): void {

		if(array_key_exists('payment', $data->body) === FALSE) {
			throw new \ApiException('Missing payment', 'missing_payment', 400);
		}

		$ePayment = new \payment\PaymentModel()
			->select(\payment\Payment::getSelection())
			->whereStructure($data->eStructure)
			->whereId($data->body['payment'])
			->get();

		if(
			$ePayment->empty() or
			$ePayment['sale']->empty()
		) {
			throw new \ApiException('Unknown payment', 'unknown_payment', 404);
		}

		if($ePayment->acceptDeposit() === FALSE) {
			throw new \ApiException('This payment can not be invoiced as a deposit', 'accept_deposit', 412);
		}

		$eSale = new SaleModel()
			->select(Sale::getSelection())
			->whereStructure($data->eStructure)
			->whereId($ePayment['sale'])
			->get();

		if($eSale->empty()) {
			throw new \ApiException('Unknown payment', 'unknown_payment', 404);
		}

		if($eSale->acceptGenerateDepositInvoice() === FALSE) {
			throw new \ApiException('This sale can not carry a deposit invoice', 'accept_generate_deposit', 412);
		}

		$data->e->merge([
			'customer' => $eSale['customer'],
			'depositSale' => $eSale,
			'depositPayment' => $ePayment
		]);

	}

	/**
	 * Les mêmes manques que ceux du web (Customer::validateInvoiceErrors()), rendus comme des erreurs de
	 * ressource plutôt qu'en bandeau : adresse de facturation incomplète, numéro de TVA absent…
	 */
	private function validateCustomer(Customer $eCustomer): void {

		$fw = new \FailWatch();

		foreach($eCustomer->getInvoiceErrors() as $error) {
			\Fail::log($error, [$eCustomer]);
		}

		if($fw->ko()) {
			throw new \ResourceApiException($fw);
		}

	}

	/**
	 * Le profil vient de la route et non du corps : facturer des ventes et facturer un acompte sont deux
	 * gestes, pas deux options d'un même geste. Les textes par défaut de la structure sont posés comme
	 * dans le formulaire web (InvoiceLib::getNew()), et 'generation' à NOW comme dans ce formulaire :
	 * une facture créée confirmée est générée dans l'appel (InvoiceLib::create()), un brouillon ne
	 * l'est qu'à sa confirmation, par la tâche de génération.
	 */
	public function getNewElement(\ApiData $data): Invoice {

		$profile = str_ends_with($data->routeInfo['requestRoute'], '/deposit') ? Invoice::DEPOSIT : Invoice::FINAL;

		return InvoiceLib::getNew($data->eStructure, $profile)
			->merge([
				'customer' => new Customer(),
				'generation' => Invoice::NOW,
				'depositSale' => new Sale(),
				'depositPayment' => new \payment\Payment()
			]);

	}

}
?>
