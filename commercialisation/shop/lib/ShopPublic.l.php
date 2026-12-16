<?php
namespace shop;

class ShopPublicLib extends ShopCrud {

	/**
	 * Applique les réglages d'apparence passés dans l'URL.
	 *
	 * Ils ne valent que pour le rendu, et seulement pour qui peut écrire sur la
	 * boutique : c'est ce qui permet à une structure d'essayer un thème sur sa
	 * propre boutique sans l'imposer à ses clients.
	 *
	 * À appeler sur toutes les pages publiques et pas seulement sur le catalogue :
	 * le tunnel de commande est précisément l'endroit où l'on voit le moins ce
	 * qu'on fait, et donc celui qu'il faut pouvoir prévisualiser.
	 */
	public static function applyCustomize(Shop $eShop): void {

		if(
			$eShop->assertWrite() === FALSE or
			get_exists('customize') === FALSE
		) {
			return;
		}

		$eShop['customDisplay'] = GET('customDisplay', [Shop::LINE, Shop::GRID], $eShop['customDisplay']);

		// La barre s'ouvre sans l'offre, pour essayer, et n'enregistre qu'avec elle (\main\CustomizeUi::getActions()).
		$eShop['customizable'] = $eShop->acceptFeature(\structure\Structure::FEATURE_DESIGN);

		// La barre de personnalisation propose la liste des thèmes : elle est
		// chargée ici, où la prévisualisation est déjà reconnue, et non dans l'UI.
		$eShop['cDesign'] = DesignLib::getAll();

		// Le thème est une référence : l'identifiant reçu est relu en base plutôt
		// que validé contre une liste. Un identifiant inconnu laisse la boutique
		// sur son thème enregistré.
		if(get_exists('customDesign')) {

			$eDesign = DesignLib::getById(GET('customDesign', 'int'));

			if($eDesign->notEmpty()) {
				$eShop['customDesign'] = $eDesign;
			}

		}

	}

	// Ce qu'applyDesign() remet aux valeurs par défaut sans l'offre, le thème à part : une référence se relit en base. L'affichage en ligne ou en grille reste, et les onglets d'une boutique collective aussi.
	public static function getPropertiesReset(Shop $eShop): array {

		$properties = array_values(array_diff(ShopLib::getPropertiesCustomize(), ['customDesign', 'customDisplay']));

		if($eShop->isShared() === FALSE) {
			$properties[] = 'customTabs';
		}

		return $properties;

	}

	// L'apparence enregistrée diffère-t-elle de celle qu'applyDesign() pose sans l'offre ? Sinon, la fin de l'offre ne change rien à la boutique.
	public static function isCustomized(Shop $eShop): bool {

		if($eShop['customDesign']['id'] !== Shop::model()->getDefaultValue('customDesign')) {
			return TRUE;
		}

		foreach(self::getPropertiesReset($eShop) as $property) {
			if($eShop[$property] !== Shop::model()->getDefaultValue($property)) {
				return TRUE;
			}
		}

		return FALSE;

	}

	public static function applyDesign(Shop $eShop): void {

		if($eShop->acceptFeature(\structure\Structure::FEATURE_DESIGN)) {
			return;
		}

		foreach(self::getPropertiesReset($eShop) as $property) {
			$eShop[$property] = Shop::model()->getDefaultValue($property);
		}

		if($eShop['customDesign']['id'] !== Shop::model()->getDefaultValue('customDesign')) {
			$eShop['customDesign'] = DesignLib::getById(Shop::model()->getDefaultValue('customDesign'));
		}

	}

	public static function validateRead(\stdClass $data, Shop $eShop, Date $eDate, \selling\Sale $eSale): void {

		if($eSale->notEmpty()) {

			if($eSale->canUpdateByCustomer() === FALSE) {
				throw new \ViewAction($data, ':authenticateAccount');
			} else if($eSale->acceptUpdateByCustomer() === FALSE) {
				throw new \RedirectAction(\shop\ShopUi::confirmationUrl($eShop, $eDate, $eSale));
			}

		}

	}

	public static function validateLogged(\stdClass $data): void {

		if($data->isLogged) {
			return;
		} else {

			if($data->eShop['anonymous']) {
				return;
			}

		}

		$data->eUser = \user\UserLib::getNew();
		$data->eUser['roleCustomer'] = TRUE;
		$data->eUser['type'] = \user\User::GET('type', 'type', match($data->eShop['type']) {
			Shop::PRO => \user\User::PRO,
			Shop::PRIVATE => \user\User::PRIVATE,
		});

		\user\ConnectionLib::loadSignUp($data);

		throw new \ViewAction($data, ':authenticateAll');

	}

	public static function validateOrder(\stdClass $data): void {

		if($data->eDate->acceptOrder() === FALSE) {
			throw new \RedirectAction(\shop\ShopUi::url($data->eShop).'?error=shop\\Date::canNotOrder');
		}

	}

	/**
	 * Une commande collective au panier n'est ni confirmée ni payée après la fermeture des commandes de sa date. Elle
	 * n'est pas encore annulée : elle expire avec les autres paniers (`SaleLib::cancelExpired()`). Une tentative de carte
	 * ouverte a pu débiter une part : la page de la commande dit qu'elle n'est pas encore tranchée.
	 */
	public static function validateSharedOrder(\stdClass $data): void {

		if($data->eDate->acceptOrder()) {
			return;
		}

		if(SharedPaymentLib::getAttemptStatus($data->eSaleWriteReference, $data->cSaleWrite) === SharedPaymentLib::ATTEMPT_OPEN) {
			throw new \RedirectAction(\shop\ShopUi::confirmationUrl($data->eShop, $data->eDate, $data->eSaleWriteReference));
		}

		throw new \RedirectAction(\shop\ShopUi::url($data->eShop).'?error=shop\\Shop::payment.sharedClosed');

	}

	public static function validateSale(\stdClass $data): void {

		if($data->cSaleWrite->empty()) {

			if(\shop\SaleLib::hasExpired($data->eShop, $data->eDate, $data->cCustomerExisting)) {
				throw new \RedirectAction(\shop\ShopUi::dateUrl($data->eShop, $data->eDate).'?error=selling\\Sale::productsBasket.expired');
			} else {
				throw new \RedirectAction(\shop\ShopUi::url($data->eShop));
			}

		}

	}

	public static function validateSaleWrite(\stdClass $data): void {

		self::validateSale($data);

		if($data->eSaleWriteReference->canWriteFromShop($data->eShop) === FALSE) {
			throw new \FailAction('shop\Sale::update.account');
		}

	}

	/**
	 * La boutique d'une adresse publique (`/shop/public/{fqn}`, ou son identifiant pour l'intégration), avant qu'aucune
	 * structure ne soit ouverte. L'adresse est publique par construction, et ce qui borne la suite est le droit du
	 * client (`Shop::canCustomerRead()`), jugé par la page avant toute ouverture.
	 */
	public static function getByAddress(?string $fqn, ?int $id): Shop {

		if($fqn === NULL and $id === NULL) {
			return new Shop();
		}

		$eShop = ($fqn !== NULL)
			? Shop::model()
				->select(['id', 'structure'])
				->whereFqn($fqn)
				->get()
			: Shop::model()
				->select(['id', 'structure'])
				->whereId($id)
				->get();

		if($eShop->empty()) {
			return $eShop;
		}

		return ShopLib::getById($eShop['id']);

	}

	/**
	 * La boutique vers laquelle renvoie l'ancienne adresse d'une boutique renommée (`shop\Redirect`), lue comme celle
	 * d'une adresse : la redirection ne porte que l'identifiant de la boutique, qui se lit ensuite par `getByAddress()`.
	 */
	public static function getRedirect(string $fqn): Shop {

		$eRedirect = Redirect::model()
			->select(['shop'])
			->whereFqn($fqn)
			->get();

		if($eRedirect->empty()) {
			return new Shop();
		}

		return self::getByAddress(NULL, $eRedirect['shop']['id']);

	}

}
