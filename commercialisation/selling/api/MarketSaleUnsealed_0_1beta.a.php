<?php
namespace selling;

/**
 * Une vente que l'application de caisse a encaissée sans pouvoir la sceller : le téléphone ne reconnait plus son poste
 * de caisse, ou l'ouverture du poste n'a jamais été reçue. Elle la déclare, et le serveur la met de côté
 * (selling\MarketDeviceSetAside sans numéro de suite), hors du marché et de ses totaux, jusqu'à ce que le gérant
 * l'ajoute au marché ou l'en laisse hors.
 *
 * La ressource se nomme par la clé que le téléphone a tirée pour la vente, et non par un identifiant : le téléphone la
 * connait avant toute réponse du serveur, et c'est par elle qu'il retrouve sa vente après un envoi resté sans réponse.
 */
class MarketSaleUnsealed_0_1betaApi extends \Api {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'market';

	// Un groupe lit sans écrire les ventes et la caisse : l'inscription à une formation écrit seule la vente de la place (`ApiData::validateCommunityWrite()`)
	const COMMUNITY_WRITE = FALSE;

	public function __construct() {

		/**
		 * Déclarer une vente que le téléphone n'a pas pu sceller, une par appel. Le corps porte la clé tirée par le
		 * téléphone pour cette vente (`key`, 32 caractères hexadécimaux minuscules), le marché (`market`), le poste
		 * que le téléphone avait pris s'il en connait un (`marketDevice`, facultatif), le motif (`reason`,
		 * `secret-missing` quand le téléphone ne reconnait plus son poste, `service-unanswered` quand l'ouverture
		 * du poste n'a jamais été reçue), puis la vente sous la forme de `POST marketSale` : `soldAt`,
		 * `discountPercent`, `discountValue`, `round`, `customer` (facultatif), de 1 à 100 lignes (`items`), de 0 à
		 * 10 règlements (`payments`, sans carte passée au TPE), et le total que le vendeur a vu
		 * (`total`, en centimes, négatif pour une consigne rendue). La forme est contrôlée en 400. Parmi les références,
		 * seul un article, un moyen de règlement ou un client d'une autre structure est refusé (MarketLib::declareFromMarket()).
		 * La vente est gardée telle qu'elle est envoyée, son total compris, sans rien recalculer, à toute heure de
		 * vente, sur un marché clôturé ou qui n'a pas encore ouvert. Un poste qui n'est pas un poste de ce marché pris
		 * par la personne de la clé d'API est ignoré.
		 *
		 * Rend 201 et la vente déclarée. La même clé renvoyée avec le même contenu rend 200 et la vente telle
		 * qu'elle est, ajoutée au marché ou laissée en dehors comprise ; avec un autre contenu, ou par une autre
		 * personne, 409 `unsealed_key_conflict`. Au-delà de 20 ventes déclarées en attente de la personne sur le
		 * marché, 412 `unsealed_limit`, et la vente reste sur le téléphone.
		 */
		$this->requestPost('marketSaleUnsealed', [], function(\ApiData $data) {

			if(array_key_exists('market', $data->body) === FALSE) {
				throw new \ApiException('Missing market', 'missing_market', 400);
			}

			// MySQL compare une chaîne à un entier par son début numérique : « 12abc » désignerait le marché 12
			if(Sale::model()->check('id', $data->body['market']) === FALSE) {
				throw new \ApiException('Unknown market', 'unknown_market', 404);
			}

			$eSaleMarket = new SaleModel()
				->select(Sale::getSelection())
				->whereStructure($data->eStructure)
				->whereProfile(Sale::MARKET)
				->whereId($data->body['market'])
				->get();

			if($eSaleMarket->empty()) {
				throw new \ApiException('Unknown market', 'unknown_market', 404);
			}

			$fw = new \FailWatch();

			$eMarketDeviceSetAside = new MarketDeviceSetAside();

			MarketDevice_0_1betaApi::writeOrRetry(function() use($data, $eSaleMarket, &$eMarketDeviceSetAside) {
				$eMarketDeviceSetAside = MarketLib::declareFromMarket($eSaleMarket, $data->body, $data->eAccessToken['user']);
			});

			$fw->validate(onKo: function(\FailWatch $fw) {

				if($fw->has('Sale::market.write')) {
					throw new \ApiException('A school can not sell', 'market_school', 412);
				}

				if($fw->has('MarketDeviceSetAside::keyConflict')) {
					throw new \ApiException('This key has been declared with another sale', 'unsealed_key_conflict', 409);
				}

				if($fw->has('MarketDeviceSetAside::declaredLimit')) {
					throw new \ApiException('Too many declared sales waiting on this market, keep this one on the device', 'unsealed_limit', 412);
				}

				throw new \ResourceApiException($fw);

			});

			if($eMarketDeviceSetAside['replayed']) {
				$data->httpCode = 200;
			} else {
				$data->httpCode = 201;
			}

			$data->pushObject(NULL, $eMarketDeviceSetAside);

		});

		/**
		 * Ce qu'est devenue la vente déclarée sous cette clé : `pending` tant que le gérant ne l'a ni ajoutée au
		 * marché ni laissée en dehors, `resumed` une fois ajoutée, avec la vente qui la porte (`sale`), `dismissed`
		 * une fois laissée en dehors. Une clé que la structure ne connait pas rend 404.
		 */
		$this->requestGet('marketSaleUnsealed/{id}', [], function(\ApiData $data) {

			$data->pushObject(NULL, $this->getDeclared($data));

		});

		/**
		 * Le téléphone dit que la vente déclarée sous cette clé a été refaite autrement : en attente, elle est laissée
		 * hors du marché au nom de la personne de la clé d'API. Rend 200 et la vente déclarée, aussi quand elle était
		 * déjà laissée en dehors. Déjà ajoutée au marché par le gérant, elle y reste, et la route rend 409
		 * `unsealed_already_resumed`. Déclarée par une autre personne, 403 `unsealed_not_owner`. Une clé que la
		 * structure ne connait pas rend 404.
		 */
		$this->requestPost('marketSaleUnsealed/{id}/manual', [], function(\ApiData $data) {

			$eMarketDeviceSetAside = $this->getDeclared($data);

			$fw = new \FailWatch();

			MarketDeviceSetAsideLib::dismissDeclared($eMarketDeviceSetAside, $data->eAccessToken['user']);

			$fw->validate(onKo: function(\FailWatch $fw) {

				if($fw->has('MarketDeviceSetAside::declaredOwner')) {
					throw new \ApiException('This sale has been declared by another user', 'unsealed_not_owner', 403);
				}

				if($fw->has('MarketDeviceSetAside::declaredResumed')) {
					throw new \ApiException('This declared sale has been added to the market', 'unsealed_already_resumed', 409);
				}

				throw new \ResourceApiException($fw);

			});

			$data->pushObject(NULL, $eMarketDeviceSetAside);

		});

		$this->element(
			'selling\MarketDeviceSetAside',
			fn(\ApiData $data) => ['id', 'key', 'outcome', 'sale'],
			[
				'outcome' => fn(\ApiData $data, MarketDeviceSetAside $e) => match($e['status']) {
					MarketDeviceSetAside::WAITING => 'pending',
					MarketDeviceSetAside::RESUMED => 'resumed',
					MarketDeviceSetAside::DISMISSED => 'dismissed',
				},
			]
		);

	}

	/** La vente déclarée de la structure sous la clé de l'adresse, que la clé ait ou non la forme attendue. */
	private function getDeclared(\ApiData $data): MarketDeviceSetAside {

		$eMarketDeviceSetAsideKey = $this->getNewElement($data);

		$lKey = new \PropertyList('create', 'api');
		$eMarketDeviceSetAsideKey->build(['key'], ['key' => $data->query['id']], $lKey);

		// Une clé mal formée n'est la clé d'aucune vente : elle se dit inconnue, comme une clé jamais déclarée
		if($lKey->getInvalid() !== []) {
			throw new \ApiException('Unknown declared sale', 'unknown_unsealed', 404);
		}

		$eMarketDeviceSetAside = MarketDeviceSetAsideLib::getDeclaredByKey($data->eStructure, $eMarketDeviceSetAsideKey['key']);

		if($eMarketDeviceSetAside->empty()) {
			throw new \ApiException('Unknown declared sale', 'unknown_unsealed', 404);
		}

		return $eMarketDeviceSetAside;

	}

	public function getNewElement(\ApiData $data): MarketDeviceSetAside {

		return new MarketDeviceSetAside([
			'structure' => $data->eStructure,
		]);

	}

}
?>
