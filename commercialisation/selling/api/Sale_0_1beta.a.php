<?php
namespace selling;

/**
 * Les ventes. Lecture seule : une vente se compose de lignes, se recalcule à chaque changement et
 * porte des transitions d'état (confirmée, préparée, livrée) que SaleLib traite comme des actions,
 * pas comme des écritures de champs — rien de tout cela ne se pilote par un PUT.
 */
class Sale_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'sales';

	// Un groupe lit sans écrire les ventes et la caisse : l'inscription à une formation écrit seule la vente de la place (`ApiData::validateCommunityWrite()`)
	const COMMUNITY_WRITE = FALSE;

	public function __construct() {

		$this->list(
			'saleList',
			[
				'?customer' => Sale::getValidator('customer'),
				'?type' => Sale::getValidator('type'),
				'?preparationStatus' => Sale::getValidator('preparationStatus'),
				'?paymentStatus' => Sale::getValidator('paymentStatus'),
				// Retrouver ses propres ventes issues d'une commande groupée. La commande, elle, est chez
				// l'animateur de la boutique : un producteur en connaît l'id sans pouvoir la lire.
				'?sharedParent' => Sale::getValidator('sharedParent'),
				'?deliveredAtFrom' => new \FilterValidator('date'),
				'?deliveredAtTo' => new \FilterValidator('date'),
			]
		);

		$this->create('sale');
		$this->read('sale/{id}');

		/**
		 * Ce qu'une vente laisse modifier dépend de son avancement, et SaleLib::getPropertiesUpdate() le
		 * sait déjà : le commentaire toujours, la date et la remise tant qu'elle n'est pas verrouillée,
		 * les frais de port et l'adresse tant que la livraison est ouverte. Le jeu de propriétés change
		 * donc d'une vente à l'autre, et la mise à jour partielle par 'properties' prend tout son sens.
		 */
		$this->update('sale/{id}');

		/**
		 * Sale::acceptDelete() porte déjà toutes les gardes du web (sale.p.php, doDelete) : ni vente
		 * sécurisée, ni vente facturée, ni vente avancée ou réglée. Le web n'y ajoute que le choix du
		 * message d'échec, dont l'API n'a que faire — son code 'accept_delete' suffit.
		 */
		$this->delete('sale/{id}');

		/**
		 * Changer le client d'une vente. Si 'customer' est absent de getPropertiesUpdate(), ce n'est pas
		 * un oubli : SaleLib::updateCustomer() reporte le client sur les lignes et sur les règlements,
		 * jette les documents déjà émis et rouvre la TVA — bien plus que l'écriture d'un champ. La route
		 * existe donc à part, comme l'écran web (sale.p.php, doUpdateCustomer).
		 */
		$this->requestPatch('sale/{id}/customer', [], function(\ApiData $data) {

			if($data->e->acceptUpdateCustomer() === FALSE) {
				throw new \ApiException('Can not update the customer of this sale', 'accept_update_customer', 412);
			}

			if(array_key_exists('customer', $data->body) === FALSE) {
				throw new \ApiException('Missing customer', 'missing_customer', 400);
			}

			$fw = new \FailWatch();

			// 'customer.check' pose le client sur la vente et rappelle SaleLib::fillVat() : c'est bien
			// $data->e['customer'] qu'on passe ensuite, et non la valeur reçue.
			$data->e->build(['customer'], $data->body, new \PropertyList('update', 'api'));

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			SaleLib::updateCustomer($data->e, $data->e['customer']);

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * L'avancement d'une vente n'est pas un champ qu'on écrit mais une suite de transitions, chacune
		 * gardée par sa règle (Sale::acceptStatus*()). Le passage par updatePreparationStatusCollection()
		 * plutôt que par updatePreparationStatus() n'est pas indifférent : lui seul exige les mentions
		 * légales de la structure avant de livrer, comme le web.
		 */
		foreach([
			'draft' => [Sale::DRAFT, fn(Sale $eSale) => $eSale->acceptStatusDraft()],
			'confirm' => [Sale::CONFIRMED, fn(Sale $eSale) => $eSale->acceptStatusConfirmed()],
			'prepare' => [Sale::PREPARED, fn(Sale $eSale) => $eSale->acceptStatusPrepared()],
			'deliver' => [Sale::DELIVERED, fn(Sale $eSale) => $eSale->acceptStatusDelivered()],
			'cancel' => [Sale::CANCELED, fn(Sale $eSale) => $eSale->acceptStatusCanceled()],
		] as $action => [$status, $accept]) {

			$this->requestPatch('sale/{id}/'.$action, [], function(\ApiData $data) use ($status, $accept) {

				if($accept($data->e) === FALSE) {
					throw new \ApiException('Can not move this sale to '.$status, 'accept_status', 412);
				}

				if($status === Sale::CANCELED) {
					\payment\TerminalLib::synchronizeBySale($data->e);
				}

				$fw = new \FailWatch();

				SaleLib::updatePreparationStatusCollection(new \Collection([$data->e]), $status);

				if($fw->ko()) {
					throw new \ResourceApiException($fw);
				}

				$data->pushObject(NULL, $this->getById($data));

			});

		}

		// Les lignes accompagnent déjà sale/{id} : cette liste sert à les paginer, une vente pouvant en
		// porter beaucoup. Les ingrédients d'une composition restent sous leur ligne : la sélection de
		// listBy() s'ajoute à celle posée ici plutôt que de la remplacer (ModuleModel::select()).
		$this->listBy('sale/{id}/itemsList', fn(\ApiData $data) => new ItemModel()
			->select(['cItemIngredient' => ItemLib::delegateByIngredientOf()])
			->whereStructure($data->eStructure)
			->whereSale($data->e)
			->whereIngredientOf(NULL));

		/**
		 * Les règlements d'une vente, remplacés en bloc : le corps porte l'état complet voulu, et ce qui
		 * n'y figure plus est supprimé (PaymentTransactionLib::replaceCollection(), comme l'écran des
		 * règlements). Un règlement existant se reconnaît à son id ; sans id, il est créé. Une carte SumUp
		 * payée se rattache à son paiement SumUp comme au formulaire, `transaction` le désignant parmi plusieurs.
		 */
		$this->requestPatch('sale/{id}/payments', [], function(\ApiData $data) {

			if($data->e->acceptUpdatePayment() === FALSE) {
				throw new \ApiException('Can not update payments of this sale', 'accept_update_payment', 412);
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

		/**
		 * Classer une vente en « jamais réglée » : les règlements posés sont effacés et le montant réglé
		 * remis à zéro (PaymentTransactionLib::updateNeverPaid()). Hors de portée de sale/{id}/payments,
		 * qui remplace des lignes de règlement mais ne sait pas atteindre ce statut, lequel n'en découle
		 * précisément pas.
		 */
		$this->requestPatch('sale/{id}/neverPaid', [], function(\ApiData $data) {

			if($data->e->acceptNeverPaid() === FALSE) {
				throw new \ApiException('Can not mark this sale as never paid', 'accept_never_paid', 412);
			}

			\payment\PaymentTransactionLib::updateNeverPaid($data->e);

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Les deux documents commerciaux d'une vente. Leurs propriétés sont construites comme dans le
		 * formulaire web, avec les mêmes valeurs par défaut, et les gardes tiennent toutes dans
		 * PdfLib::generateBusinessFromInput() — vente non vide, documents activés pour ce type de client,
		 * statut compatible. Le web n'y ajoute que canDocument() : le bon de livraison à qui vend, le bon de
		 * commande à qui gère la structure, que la route du bon de commande ajoute au droit de la vente par
		 * `Sale::canManage()`, `canDocument()` prenant le type en argument. Le téléchargement suit `Pdf::canRead()`,
		 * ouvert à qui vend.
		 *
		 * La génération rend l'URL du document sur le site, qui demande une session. Sous une clé, le
		 * PDF se télécharge par le GET de la même route, qui rend la dernière version produite.
		 *
		 * L'envoi part sur le dernier document produit et jamais envoyé : pour renvoyer, il faut d'abord
		 * en générer une nouvelle version. Rappeler l'envoi échoue alors sur 'fileEmpty' plutôt que sur
		 * 'fileAlreadySent', la recherche ne retenant que les documents à emailedAt nul — c'est le message
		 * du web, qu'on ne corrige pas d'un côté seulement. Le destinataire est l'adresse que le client
		 * réserve à ce type de document, à défaut son adresse principale ; sans aucune des deux, l'appel
		 * échoue plutôt que d'envoyer dans le vide.
		 */
		foreach([
			'deliveryNote' => Pdf::DELIVERY_NOTE,
			'orderForm' => Pdf::ORDER_FORM,
		] as $action => $type) {

			$addValidate = match($type) {
				Pdf::DELIVERY_NOTE => [],
				Pdf::ORDER_FORM => ['canManage']
			};

			$this->requestPatch('sale/{id}/'.$action, [], function(\ApiData $data) use ($type) {

				$fw = new \FailWatch();

				$ePdf = PdfLib::generateBusinessFromInput($type, $data->e, $data->body);

				if($fw->ko()) {
					throw new \ResourceApiException($fw);
				}

				$data->push('id', $ePdf['id']);
				$data->push('type', $ePdf['type']);
				$data->push('url', \Lime::getUrl().PdfUi::url($ePdf));

			}, addValidate: $addValidate);

			$this->requestGet('sale/{id}/'.$action, [], function(\ApiData $data) use ($type) {

				$ePdf = PdfLib::getOne($data->e, $type);
				$content = $ePdf->empty() ? NULL : PdfLib::getContent($ePdf);

				if($content === NULL) {
					throw new \ApiException('This sale has no such document', 'no_document', 412);
				}

				$data->pushPdf($content, new PdfUi()->getFilename($type, $data->eStructure, $data->e));

			});

			$this->requestPatch('sale/{id}/send'.ucfirst($action), [], function(\ApiData $data) use ($type) {

				$fw = new \FailWatch();

				// La structure du jeton plutôt que $data->e['structure'] : sendEmailBySale() lit sa
				// configuration et ses gabarits d'email, et c'est de toute façon la même.
				PdfLib::sendEmailBySale($data->eStructure, $data->e, $type);

				if($fw->ko()) {
					throw new \ResourceApiException($fw);
				}

				$data->pushObject(NULL, $this->getById($data));

			}, addValidate: $addValidate);

		}

		/**
		 * Ajouter des lignes à une vente déjà créée. Le passage par ItemLib::createCollection() n'est
		 * pas une commodité : il ne recalcule la vente qu'une fois pour tout le lot et rend leur
		 * disponibilité aux offres, là où autant d'appels à saleItem recalculeraient autant de fois.
		 *
		 * PATCH et non POST : la vente existe déjà, l'appel la modifie. La route porte son id, donc
		 * ModuleApi::load() la charge et la filtre par structure comme pour n'importe quelle route à id.
		 */
		$this->requestPatch('sale/{id}/addProducts', [], function(\ApiData $data) {

			if($data->e->acceptCreateItems() === FALSE) {
				throw new \ApiException('Can not add products to this sale', 'accept_create_items', 412);
			}

			$fw = new \FailWatch();

			$cItem = ItemLib::buildFromInput($data->e, $data->body, TRUE, 'api');

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			ItemLib::createCollection($data->e, $cItem);

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Le profil départage les quatre ressources qui portent selling\Sale : celle-ci ne rend que les
		 * ventes ordinaires, la caisse ayant les siennes (Market_0_1betaApi, MarketSale_0_1betaApi) et
		 * les commandes de boutique partagée la leur (SharedSale_0_1betaApi).
		 *
		 * Une vente issue d'une boutique partagée rend en plus son rattachement : la commande groupée
		 * qui l'a produite, le client de la boutique, et la structure qui la porte — celle-ci parce que
		 * ces ventes-là sortent aussi sous sharedSale/{id}/salesList, où elles appartiennent à autant de
		 * producteurs différents. Une vente ordinaire n'a aucun des trois.
		 *
		 * Les lignes et l'historique accompagnent une vente désignée — celle qu'on lit par son id, celle
		 * qu'on vient de créer — mais jamais la liste, qui n'a pas à traîner toutes les lignes de
		 * chacune. La création est la seule route sans {id} qui rende une vente précise.
		 */
		$this->element(
			'selling\Sale',
			fn(\ApiData $data, Sale $e) => [
				'id', 'document', 'customer',
				'type', 'taxes', 'hasVat', 'vatApplication',
				'priceExcludingVat', 'priceIncludingVat', 'vat',
				'discountPercent', 'discountValue', 'shipping', 'shippingVatRate',
				'itemsCount', 'organic', 'conversion', 'nature',
				'preparationStatus', 'paymentStatus', 'paymentAmount', 'closed',
				'invoice', 'shop', 'shopShared', 'shopDate', 'shopPoint', 'shopComment',
				'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'deliveryCountry',
				// Le commentaire interne reste à la structure qui tient la vente : sous sharedSale/{id}/salesList,
				// l'animateur d'une boutique partagée reçoit aussi les ventes de ses partenaires. `secured` aussi,
				// qui ne dit que le refus d'une suppression que seule cette structure peut demander.
				...($e['structure']->is($data->eStructure) ? ['comment', 'secured'] : []),
				'deliveredAt', 'paidAt',
				...(($e['sharedParent'] ?? new Sale())->notEmpty() ? ['sharedParent', 'sharedCustomer', 'structure', 'structureName'] : []),
				...($this->isList($data) ? [] : ['items', 'events', 'payments', 'stripeRefundSent', 'readerCheckoutSent'])
			],
			[
				// La colonne items compte les lignes ; le tableau des lignes prend le nom items,
				// celui de la ressource saleItem, et le compteur est renommé pour leur laisser la place.
				'itemsCount' => fn(\ApiData $data, Sale $e) => $e['items'],
				'items' => fn(\ApiData $data, Sale $e) => $data->exportCollection($e['cItem']),
				'events' => fn(\ApiData $data, Sale $e) => $data->exportCollection($e['cHistory']),
				// Le nom du producteur d'une vente fille, que l'animateur lit sur la page de la date et
				// qu'aucune route ne lui rend autrement.
				'structureName' => fn(\ApiData $data, Sale $e) => $e['structure']['name'],
				'payments' => fn(\ApiData $data, Sale $e) => self::getPayments($e['cPayment']),
				// La demande de remboursement se reconnaît à l'onlineCheckoutId du règlement, qui ne sort pas
				'stripeRefundSent' => fn(\ApiData $data, Sale $e) => $e->isOnlineRefundSent(),
				'readerCheckoutSent' => fn(\ApiData $data, Sale $e) => $e['readerCheckoutSent'],
			],
			fn(Sale $e) => $e['profile'] === Sale::SALE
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
	 * Les règlements d'une transaction en sortie, à plat, dans la forme que leur remplacement reçoit
	 * (`sale/{id}/payments`, `invoice/{id}/payments`) : une vente, une facture et une vente de caisse les rendent ainsi,
	 * comme le refus d'un remplacement de mode (`marketDevice/{id}/replacePayment`).
	 *
	 * `locked` rend le refus de Payment::acceptUpdate(), qui croise cinq colonnes dont `externalId`, qui ne sort pas. Une vente
	 * de caisse ne rend ni l'id ni la date : ses règlements se désignent par leur mode (`marketSale/{id}/payment`), et
	 * la vente porte déjà paidAt. Ailleurs, l'id sert à les remplacer.
	 */
	public static function getPayments(\Collection $cPayment, bool $market = FALSE): array {

		return $cPayment->makeArray(fn(\payment\Payment $ePayment) => [
			...($market ? [] : ['id' => $ePayment['id']]),
			'method' => $ePayment['method']->empty() ? NULL : $ePayment['method']['id'],
			'methodName' => $ePayment['methodName'],
			'amountIncludingVat' => $ePayment['amountIncludingVat'],
			'status' => $ePayment['status'],
			...($market ? [] : ['paidAt' => $ePayment['paidAt']]),
			'locked' => ($ePayment->acceptUpdate() === FALSE)
		]);

	}

	/**
	 * getSelection() n'est empruntée que par getById() (ModuleApi::list() passe par la sélection du
	 * module) : les lignes, l'historique et l'envoi au TPE ne sont donc chargés que pour la route sale/{id}.
	 */
	public function getSelection(\ModuleModel $m): array {

		return parent::getSelection($m) + [
			'cItem' => ItemLib::delegateBySale(),
			'cHistory' => HistoryLib::delegateBySale(),
			// Sale::acceptUpdatePayment() lit cPayment : la sélection est nécessaire, pas seulement utile
			'cPayment' => \payment\PaymentTransactionLib::delegateBySale(),
			'readerCheckoutSent' => fn(Sale $e) => \payment\TerminalLib::isSentBySale($e)
		];

	}

	public function getList(\ApiData $data): SaleModel {

		return $this->getNewModel($data)
			->whereCustomer(fn() => $data->get('customer'), if: $data->exists('customer'))
			->whereType(fn() => $data->get('type'), if: $data->exists('type'))
			->wherePreparationStatus(fn() => $data->get('preparationStatus'), if: $data->exists('preparationStatus'))
			->wherePaymentStatus(fn() => $data->get('paymentStatus'), if: $data->exists('paymentStatus'))
			->whereSharedParent(fn() => $data->get('sharedParent'), if: $data->exists('sharedParent'))
			->whereDeliveredAt('>=', fn() => $data->get('deliveredAtFrom'), if: $data->exists('deliveredAtFrom'))
			->whereDeliveredAt('<=', fn() => $data->get('deliveredAtTo'), if: $data->exists('deliveredAtTo'));

	}

	/**
	 * Filtrer sur la structure du jeton et non sur Sale::canRead() : celui-ci ouvre aussi les ventes
	 * d'une boutique partagée avec une autre structure, qui n'ont pas à sortir par cette API.
	 */
	public function getNewModel(\ApiData $data): SaleModel {

		return new SaleModel()
			->whereStructure($data->eStructure)
			->whereProfile(Sale::SALE);

	}

	/**
	 * 'source' vaut sale-direct dès la construction : le corps de la requête n'est pas encore lu ici, et de
	 * toute façon l'API ne crée pas de vente sur catalogue.
	 * 'shop' et 'shopDate' sont attendus vides par les callbacks de date et par ItemLib::prepareCreate().
	 */
	public function getNewElement(\ApiData $data): Sale {

		return new Sale([
			'structure' => $data->eStructure,
			'profile' => Sale::SALE,
			'source' => 'sale-direct',
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date()
		]);

	}

}
?>
