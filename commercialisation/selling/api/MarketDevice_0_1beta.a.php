<?php
namespace selling;

/**
 * Le service d'un appareil de caisse sur un marché : selling\MarketDevice. Une ligne par service, prise avant le
 * premier envoi et rendue quand l'appareil n'a plus rien à envoyer. La clé est propre au service.
 *
 * La ressource n'expose que ce qu'elle écrit elle-même, la prise, le rendu, la lecture et le remplacement du mode
 * d'un règlement sous le service : aucune création, modification ni suppression de ModuleApi. L'état du service, sa
 * séquence et son heure de rendu ne s'écrivent que par MarketDeviceLib, et sont signés.
 *
 * Le service porte le compte du porteur du jeton qui l'a pris, seul à pouvoir envoyer sous lui. Le rendu suit la
 * règle de l'écran (`MarketDevice::canReturnBy()`) : le preneur, ou un administrateur.
 */
class MarketDevice_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'market';

	// Un groupe lit sans écrire les ventes et la caisse : l'inscription à une formation écrit seule la vente de la place (`ApiData::validateCommunityWrite()`)
	const COMMUNITY_WRITE = FALSE;

	public function __construct() {

		$this->read('marketDevice/{id}');

		/**
		 * Prendre un service sur un marché qui vend. L'appareil tire pour ce service une clé (`key`, uuid v4) et un
		 * secret (`secret`, 32 octets aléatoires en 64 caractères hexadécimaux minuscules), sous lequel il scelle
		 * chaque vente qu'il envoie. Le secret n'est jamais rendu, ni ici ni par aucune autre route : l'appareil le
		 * garde. La même prise renvoyée, même clé et même secret, rend le service déjà pris, avec un code 200 au
		 * lieu de 201, même si le marché a cessé de vendre depuis : une réponse perdue se rattrape en rejouant la
		 * prise à l'identique. La même clé avec un autre secret est refusée en 412, sans rien changer au service.
		 */
		$this->requestPost('marketDevice', [], function(\ApiData $data) {

			$this->validateCreateReadOnly($data);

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

			// Le service est au porteur du jeton, et non au compte technique sous lequel une clé s'exécute
			$data->e = new MarketDevice([
				'structure' => $data->eStructure,
				'market' => $eSaleMarket,
				'user' => $data->eAccessToken['user'],
			]);

			$data->e->build(MarketDeviceLib::getPropertiesCreate(), $data->body, new \PropertyList('create', 'api'));

			if($fw->ok()) {
				self::writeOrRetry(fn() => MarketDeviceLib::create($data->e));
			}

			$fw->validate(onKo: function(\FailWatch $fw) {

				if($fw->has('Sale::canNotSell')) {
					throw new \ApiException('Market is not selling', 'market_not_selling', 412);
				}

				if($fw->has('Sale::market.write')) {
					throw new \ApiException('A school can not sell', 'market_school', 412);
				}

				if($fw->has('MarketDevice::market.online')) {
					throw new \ApiException('This market sells online, no device can take a service', 'market_online', 412);
				}

				if(
					$fw->has('MarketDevice::limitCreated') or
					$fw->has('MarketDevice::limitOpen')
				) {
					throw new \ApiException('Too many devices on this market', 'market_device_limit', 412);
				}

				if($fw->has('MarketDevice::secret.taken')) {
					throw new \ApiException('This key is taken by a service with another secret', 'market_device_key_taken', 412);
				}

				if($fw->has('MarketDevice::key.returned')) {
					throw new \ApiException('This service has been returned, take a new one with a new key', 'market_device_key_returned', 412);
				}

				throw new \ResourceApiException($fw);

			});

			if($data->e['replayed']) {
				$data->httpCode = 200;
			} else {
				$data->httpCode = 201;
			}

			$data->set('id', $data->e['id']);

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Rendre un service. L'appareil déclare son dernier numéro de vente et une file vide : le rendu est refusé
		 * tant qu'une vente reste à envoyer, et tant que le poste retient une vente en cours, qui se termine sur son
		 * appareil ou se transfère d'abord (`MarketDevice::returnDraftsHeld`, le refus de
		 * MarketDeviceLib::returnService() rendu tel quel). Renvoyé sur un service déjà rendu, il rend le service tel
		 * quel.
		 */
		$this->requestPatch('marketDevice/{id}/return', [], function(\ApiData $data) {

			// Une clé n'est délivrée qu'à un administrateur, la caisse mobile sert aussi un vendeur : rendre le service
			// d'un collègue arrêterait sa caisse.
			if($data->e->canReturnBy($data->eAccessToken['user']) === FALSE) {
				throw new \ApiException('Only the person who took this service, or an administrator, can return it', 'market_device_not_allowed', 403);
			}

			$fw = new \FailWatch();

			self::writeOrRetry(fn() => MarketDeviceLib::returnService($data->e, $data->body, $data->eAccessToken['user']));

			$fw->validate(onKo: function(\FailWatch $fw) {

				if($fw->has('MarketDevice::pending.notEmpty')) {
					throw new \ApiException('The device still has sales to send', 'market_device_pending', 412);
				}

				throw new \ResourceApiException($fw);

			});

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Déclarer perdu un appareil resté ouvert à la clôture du marché, comme le fait la page de clôture
		 * (`doDeclareLost`, commercialisation/selling/page/marketDevice.p.php, MarketDeviceLib::declareLost()) : le
		 * service quitte les postes ouverts, ses brouillons sont effacés et le constat est signé au nom de la personne
		 * du jeton. C'est une décision de gérant (`MarketDevice::canDeclareLostBy()`), que le vendeur ne prend pas.
		 *
		 * L'état ne se lit pas ici : le Lib le relit sous verrou et refuse sous `MarketDevice::lost`, avec le message de
		 * la page, un service rendu, déjà déclaré perdu ou d'un marché pas encore clôturé. La caisse distingue ces cas
		 * par l'état du marché et du service qu'elle lit déjà. La réponse rend le service sous la forme de
		 * GET marketDevice/{id}.
		 */
		$this->requestPatch('marketDevice/{id}/lost', [], function(\ApiData $data) {

			$eUser = $data->eAccessToken['user'];

			// La caisse mobile sert aussi un vendeur, et la perte est une décision de gérant
			if($data->e->canDeclareLostBy($eUser) === FALSE) {
				throw new \ApiException('Only a person who manages the structure can declare a device lost', 'market_device_lost_not_allowed', 403);
			}

			$fw = new \FailWatch();

			self::writeOrRetry(fn() => MarketDeviceLib::declareLost($data->e, $eUser));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Remplacer le mode d'un règlement d'une vente déjà envoyée et payée, comme le fait la caisse de l'appareil
		 * (`doReplacePayment` de selling/marketDevice, MarketLib::replaceFromMarketDevice()). Le règlement se désigne
		 * par son mode d'avant (`from`), et prend le mode d'après (`to`), à l'heure du geste sur l'appareil
		 * (`replacedAt`, `AAAA-MM-JJ HH:MM:SS`, ramenée à l'heure du serveur si elle la dépasse).
		 *
		 * La vente se désigne de deux façons, exactement une par appel. Par `sequence`, le numéro qu'a donné ce service
		 * à une vente qu'il a envoyée, y compris après le rendu du service. Par `sale`, l'id d'une vente du marché que
		 * l'appareil montre sans l'avoir encaissée, sous un service encore ouvert. Le sceau (`replaceSeal`) est le
		 * HMAC-SHA256, sous le secret du service, de la forme scellée de l'acte (MarketDeviceLib::getCanonicalReplace()
		 * par le numéro, getCanonicalReplaceSale() par l'id). Les identifiants et le numéro sont des entiers json.
		 *
		 * Seul le preneur du service remplace sous lui, et l'historique de la vente garde le mode remplacé au nom de la
		 * personne du jeton et du service. La cagnotte n'est pas un mode d'après : comme sur `marketSale/{id}/payment`,
		 * elle reste un geste de la caisse, devant le client. La réponse rend la vente ; le même acte rejoué après une
		 * réponse perdue la rend aussi en 200, sans rien écrire de plus.
		 *
		 * Un refus sur une vente retrouvée, le sceau accepté, joint sous `data.payments` de son erreur les règlements
		 * que le serveur garde à la vente, sous la forme de GET marketSale/{id}, comme la caisse les rend à son poste.
		 * L'interblocage (`market_device_retry`) et un fail que la route ne nomme pas sortent sans.
		 */
		$this->requestPatch('marketDevice/{id}/replacePayment', [], function(\ApiData $data) {

			$body = $data->body;

			if(
				array_key_exists('sale', $body) === array_key_exists('sequence', $body) or
				is_int($body['sale'] ?? $body['sequence'] ?? NULL) === FALSE or
				is_int($body['from'] ?? NULL) === FALSE or
				is_int($body['to'] ?? NULL) === FALSE
			) {
				throw new \ApiException('Name the sale by sale or by sequence, and the methods from and to, as integers', 'invalid_replace', 400);
			}

			$cMethod = \payment\MethodLib::getForMarketDevice($data->eStructure);

			if(
				$cMethod->offsetExists($body['to']) and
				$cMethod[$body['to']]['fqn'] === \payment\MethodLib::WALLET
			) {
				throw new \ApiException('The wallet is a gesture of the cash register, in front of the customer', 'replace_wallet', 412);
			}

			$eSaleMarket = new SaleModel()
				->select(Sale::getSelection())
				->whereStructure($data->eStructure)
				->whereId($data->e['market'])
				->get();

			// Le service est la clé : le Lib la relit sous le marché, et juge le preneur sur la personne du jeton
			$input = ['key' => $data->e['key']] + $body;

			$eSale = new Sale();

			$fw = new \FailWatch();

			self::writeOrRetry(function() use($eSaleMarket, $input, $data, &$eSale) {
				MarketLib::replaceFromMarketDevice($eSaleMarket, $input, $data->eAccessToken['user'], $eSale);
			});

			$fw->validate(onKo: function(\FailWatch $fw) use($data, $eSale) {

				$e = self::getReplaceRefusal($fw);

				// Un refus sur une vente retrouvée rend les règlements que le serveur lui garde, sous la forme de
				// GET marketSale/{id} : l'appareil les montre à la place des siens, comme la caisse de doReplacePayment.
				// Le repli ResourceApiException sort par sa propre branche, qui ne rend pas de détail.
				// L'id de la vente porte la délégation des règlements, qui ne se charge pas sans lui.
				if(
					$eSale->notEmpty() and
					$e instanceof \ResourceApiException === FALSE
				) {

					$eSaleRead = new SaleModel()
						->select(['id', 'cPayment' => MarketSale_0_1betaApi::getSaleDelegates()['cPayment']])
						->whereStructure($data->eStructure)
						->whereId($eSale)
						->get();

					$e->setData(['payments' => Sale_0_1betaApi::getPayments($eSaleRead['cPayment'], market: TRUE)]);

				}

				throw $e;

			});

			$data->pushObject(NULL, new SaleModel()
				->select(Sale::getSelection() + MarketSale_0_1betaApi::getSaleDelegates())
				->whereStructure($data->eStructure)
				->whereId($eSale)
				->get());

		});

		// Un vendeur qui lit le service d'un collègue en reçoit l'état, sans la clé, le maillon ni les ventes en attente,
		// que market/{id}/devicesList ne rend pas non plus
		$this->element(
			'selling\MarketDevice',
			fn(\ApiData $data, MarketDevice $e) => [
				'id', 'market', 'status', 'sequence', 'takenAt', 'lastSeenAt', 'returnedAt', 'lost', 'lostAt',
				...(self::canReadKey($data, $e) ? ['key', 'chainHash', 'pending'] : [])
			],
			[
				'market' => fn(\ApiData $data, MarketDevice $e) => $e['market']['id'],
				// L'heure de création de la ligne est celle de la prise de service
				'takenAt' => fn(\ApiData $data, MarketDevice $e) => $e['createdAt'],
				// Comme dans market/{id}/devicesList : un service perdu n'est pas rendu, son statut reste open
				'lost' => fn(\ApiData $data, MarketDevice $e) => ($e['lostAt'] !== NULL),
			]
		);

	}

	/**
	 * Le droit se lit pour la personne du jeton : sous une clé, la personne en ligne est le compte de l'API, et celle de
	 * la clé administre la structure. L'appel est ici et non dans la closure des propriétés, dont
	 * ApiDocLib::getObjectFields() prend toute chaîne entre apostrophes pour un nom de champ.
	 */
	private static function canReadKey(\ApiData $data, MarketDevice $e): bool {
		return $e->canReadKeyBy($data->eAccessToken['user']);
	}

	/**
	 * Le refus d'un remplacement de mode, sous le code que l'appareil traduit : un fail que la route ne nomme pas sort
	 * sous son nom.
	 */
	private static function getReplaceRefusal(\FailWatch $fw): \ApiException {

		if(
			$fw->has('MarketDevice::replaceInput') or
			$fw->has('Sale::marketSequence.check') or
			$fw->has('Sale::marketSequence.last') or
			$fw->has('Sale::marketSequence.required')
		) {
			return new \ApiException('The replacement is not valid', 'invalid_replace', 400);
		}

		if($fw->has('MarketDevice::owner')) {
			return new \ApiException('This service has been taken by another user', 'market_device_not_owner', 403);
		}

		if($fw->has('MarketDevice::replaceService')) {
			return new \ApiException('This service has been returned, a sale named by its id needs an open one', 'market_device_returned', 412);
		}

		if($fw->has('MarketDevice::replaceSeal')) {
			return new \ApiException('The seal does not match the replacement', 'replace_seal', 412);
		}

		if(
			$fw->has('MarketDevice::ticketUnknown') or
			$fw->has('MarketDevice::replaceSale')
		) {
			return new \ApiException('Unknown sale', 'unknown_sale', 404);
		}

		if($fw->has('Payment::method.replaceUnknown')) {
			return new \ApiException('No payment of this sale has this method, it has been changed', 'payment_method_changed', 409);
		}

		if($fw->has('Payment::method.replaceClosed')) {
			return new \ApiException('This sale is closed', 'replace_closed', 412);
		}

		if($fw->has('Payment::method.replaceTarget')) {
			return new \ApiException('This method can not replace a payment', 'replace_target', 412);
		}

		if($fw->has('Payment::method.replaceExists')) {
			return new \ApiException('This sale already has a payment with this method', 'replace_exists', 412);
		}

		// Un règlement encaissé, ou payé par carte au TPE ou en ligne, ne change plus de mode
		if(
			$fw->has('Payment::notUpdatable') or
			$fw->has('Payment::method.replaceCard')
		) {
			return new \ApiException('This payment can not be replaced any more', 'replace_not_updatable', 412);
		}

		if($fw->has('Payment::method.replaceSumup')) {
			return new \ApiException('This payment can not be switched to SumUp', 'replace_sumup', 412);
		}

		return new \ResourceApiException($fw);

	}

	/**
	 * Le rattrapage de l'interblocage vit dans le Lib (MarketDeviceLib::writeOrFail()), que la session emprunte
	 * aussi : l'API ne fait que traduire son refus en 409, pour que l'appareil renvoie après une pause. Seul ce
	 * refus se traduit ici : un autre levé par la même écriture suit le chemin de l'appelant.
	 */
	public static function writeOrRetry(\Closure $write): void {

		$fw = new \FailWatch();

		MarketDeviceLib::writeOrFail($write);

		if($fw->has('MarketDevice::retry')) {
			throw new \ApiException('Deadlock, send it again after a pause', 'market_device_retry', 409);
		}

	}

	public function getNewModel(\ApiData $data): MarketDeviceModel {

		return new MarketDeviceModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): MarketDevice {

		// Le preneur dit aussi les champs que la ressource rend, parmi lesquels POST marketDevice refuse ceux qu'il n'écrit
		// pas (validateCreateReadOnly())
		return new MarketDevice([
			'structure' => $data->eStructure,
			'user' => $data->eAccessToken['user'],
		]);

	}

}
?>
