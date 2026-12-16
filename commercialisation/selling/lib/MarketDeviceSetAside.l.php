<?php
namespace selling;

class MarketDeviceSetAsideLib extends MarketDeviceSetAsideCrud {

	/**
	 * L'empreinte se calcule sur la forme scellée (MarketDeviceLib::getCanonical()), dont les clés sont reposées
	 * dans un ordre fixe, et non sur le json relu, que MySQL réordonne.
	 *
	 * Une mise de côté du lot L2a ne garde que l'en-tête de la vente (isHeaderOnly()), sous l'empreinte d'alors :
	 * une ligne signée ne se réécrit jamais, elle se vérifie donc toujours par la formule qui l'a signée.
	 */
	public static function getSha256(array $content): string {

		if(self::isHeaderOnly($content)) {
			return hash('sha256', json_encode([
				'key' => $content['key'],
				'sequence' => $content['sequence'],
				'chainHash' => $content['chainHash'],
				'soldAt' => $content['soldAt'],
			]));
		}

		return hash('sha256', MarketDeviceLib::getCanonical($content));

	}

	/** L'en-tête seul d'une vente, que gardaient les mises de côté écrites avant le lot L2b. */
	public static function isHeaderOnly(array $content): bool {

		$keys = array_keys($content);
		sort($keys);

		return ($keys === ['chainHash', 'key', 'sequence', 'soldAt']);

	}

	/**
	 * Met de côté un envoi qui ne peut pas devenir une vente, sous sa forme scellée
	 * (MarketDeviceLib::buildContent()) : la vente entière est gardée signée, hors des totaux, en attendant que le
	 * gérant la reprenne. Le même envoi renvoyé rend la ligne déjà gardée, qui porte alors `replayed`. Au plafond,
	 * l'envoi est refusé en fail et reste dans l'appareil.
	 *
	 * L'appelant pose le motif quand il tient au contenu de l'envoi (sceau, numéro, articles, règlements, calcul).
	 * Sinon il se fixe ici, sur le service lu sous le verrou de l'appareil, et non chez l'appelant, qui a lu le
	 * service avant l'attente : un service rendu entre-temps donne SERVICE_RETURNED, quel que soit l'état du
	 * marché, puisque c'est lui qui dit pourquoi la séquence n'a pas avancé. Sinon, l'appelant a vu un marché fini.
	 *
	 * Un service ouvert avance comme pour une vente reçue (MarketDeviceLib::advance()), sans quoi il ne pourrait
	 * jamais être rendu, sauf sur un sceau faux : rien ne dit que l'envoi vient de l'appareil qui tient le secret,
	 * et il ne doit ni déplacer la séquence attendue ni lever d'alerte en son nom. Un service rendu n'écrit que
	 * `lastSeenAt` : sa séquence est signée au rendu, et le numéro reste sur la ligne mise de côté.
	 *
	 * La vente renvoyée sous un poste après avoir été déclarée sans sceau porte sa déclaration
	 * (`$eMarketDeviceSetAsideDeclared`, vide sinon, MarketLib::getDeclaredFromMarket()), jugée sous son verrou : en
	 * attente, elle est laissée hors du marché au nom du vendeur, la vente ne restant en attente qu'une fois, sous cette mise de côté ; déjà ajoutée ou laissée
	 * hors du marché, la mise de côté prend le motif UNSEALED_DONE, qui ne se reprend pas.
	 *
	 * Verrous : l'appareil, la déclaration, puis la chaîne. Pas de verrou du marché.
	 */
	public static function create(MarketDeviceSetAside $e, MarketDeviceSetAside $eMarketDeviceSetAsideDeclared = new MarketDeviceSetAside()): void {

		$e->expects(['structure', 'market', 'marketDevice', 'sequence', 'content', 'reason', 'user']);

		$e['sha256'] = self::getSha256($e['content']);

		// sign() se connecte sous la transaction, où la base de la structure ne se migre pas
		\structure\StructureLib::connectDatabase($e['structure']);

		MarketDeviceSetAside::model()->beginTransaction();

		try {

			$eMarketDeviceLocked = MarketDeviceLib::lock($e['marketDevice']);

			$eMarketDeviceSetAsideSent = MarketDeviceSetAside::model()
				->select(MarketDeviceSetAside::getSelection())
				->whereMarketDevice($e['marketDevice'])
				->whereSequence($e['sequence'])
				->whereSha256($e['sha256'])
				->get();

			// Les deux sorties suivantes n'ont rien écrit : commit() ne fait que rendre le verrou de l'appareil
			if($eMarketDeviceSetAsideSent->notEmpty()) {

				MarketDeviceSetAside::model()->commit();

				$e->merge($eMarketDeviceSetAsideSent);
				$e['replayed'] = TRUE;

				return;

			}

			// Seules les lignes que le gérant n'a pas encore reprises ou écartées comptent : son geste rouvre la place,
			// et le renvoi que l'appareil a gardé passe (SEND_KEEP). Compté sous le verrou de l'appareil, le plafond par
			// appareil est exact. Celui du marché peut être dépassé de quelques lignes par des appareils qui mettent de
			// côté au même instant, ce qui est accepté plutôt que de verrouiller le marché
			if(
				MarketDeviceSetAside::model()
					->whereMarketDevice($e['marketDevice'])
					->whereStatus(MarketDeviceSetAside::WAITING)
					->count() >= SellingSetting::MARKET_DEVICE_SET_ASIDE_BY_DEVICE or
				MarketDeviceSetAside::model()
					->whereMarket($e['market'])
					->whereStatus(MarketDeviceSetAside::WAITING)
					->count() >= SellingSetting::MARKET_DEVICE_SET_ASIDE_BY_MARKET
			) {
				MarketDeviceSetAside::model()->commit();
				MarketDeviceSetAside::fail('limitReached');
				return;
			}

			$e['reason'] ??= match($eMarketDeviceLocked['status']) {
				MarketDevice::OPEN => MarketDeviceSetAside::AFTER_CLOSE,
				MarketDevice::RETURNED => MarketDeviceSetAside::SERVICE_RETURNED,
			};

			if($eMarketDeviceSetAsideDeclared->notEmpty()) {

				$eMarketDeviceSetAsideDeclared = self::lock($eMarketDeviceSetAsideDeclared);

				if($eMarketDeviceSetAsideDeclared->isWaiting() === FALSE) {
					$e['reason'] = MarketDeviceSetAside::UNSEALED_DONE;
				}

			}

			// L'heure de réception est signée : elle se lit avant l'insertion, que le défaut NOW() laisserait sans valeur sur l'élément
			$e['createdAt'] = MarketDeviceSetAside::model()->now();

			parent::create($e);

			if(
				$eMarketDeviceSetAsideDeclared->notEmpty() and
				$eMarketDeviceSetAsideDeclared->isWaiting()
			) {
				self::handle($eMarketDeviceSetAsideDeclared, MarketDeviceSetAside::DISMISSED, new Sale(), $e['user']);
			}

			if(
				$eMarketDeviceLocked->isOpen() and
				$e['reason'] !== MarketDeviceSetAside::SEAL_INVALID
			) {
				MarketDeviceLib::advance($e['marketDevice'], $eMarketDeviceLocked, $e['sequence'], $e['content']['chainHash']);
			} else {
				MarketDeviceLib::see($e['marketDevice']);
			}

			\securing\SignatureLib::sign($e['structure'], \securing\Signature::MARKET_DEVICE_SET_ASIDE, $e['id'], self::getSignatureData($e));

			MarketDeviceSetAside::model()->commit();

		} catch(\Throwable $exception) {

			MarketDeviceSetAside::model()->rollBack();

			throw $exception;

		}

		$e['replayed'] = FALSE;

		$eSaleMarket = new Sale(['id' => $e['market']['id'], 'structure' => $e['structure']]);

		// Une vente qui porte des cartes les fait entrer aux cartes à vérifier quand une autre vente du poste en compte
		// déjà une, ou quand elle-même ne se reprendra pas (`\payment\TerminalLib::getCardsUnpaid()`). L'annonce
		// passe avant l'écartement, qui peut lever et dont elle ne dépend pas
		if(MarketDeviceLib::getCheckouts($e['content']) !== []) {
			MarketDeviceLib::notifyCards($eSaleMarket);
		}

		// Un marché annulé ne reprend plus aucune vente : celle qu'il reçoit encore, payée par carte, est laissée hors
		// du marché sans attendre de gérant, et n'a rien à annoncer qui attende (dismissByMarket()). L'état du marché
		// se lit après le commit, comme l'annulation relit ses ventes en attente après le sien : celle des deux qui
		// valide la seconde voit l'autre
		if(in_array($e['id'], self::dismissByMarket($eSaleMarket), TRUE) === FALSE) {

			// Après le commit, et non dans la transaction : emit() avale toute erreur, et un interblocage sur la tâche,
			// que deux appareils du même marché visent en même temps, ferait défaire par la base la mise de côté et son
			// maillon, que le commit qui suit ne validerait plus sans que rien le dise. Une mise de côté validée ne se
			// défait plus, sa notification ne peut donc pas lui survivre
			NotificationLib::marketDeviceSetAside($e['structure'], $e['market']);

		}

	}

	/**
	 * Met de côté la vente que le téléphone a encaissée sans pouvoir la sceller et qu'il déclare
	 * (MarketLib::declareFromMarket()), sans poste quand le serveur n'en connait aucun, toujours sans numéro de suite.
	 * Elle attend le gérant comme toute mise de côté, sur tout marché, clôturé compris.
	 *
	 * La clé tirée par le téléphone la retrouve : la même clé et le même contenu, au nom de la même personne sur la
	 * même structure, rendent la ligne telle qu'elle est, qui porte alors `replayed`, sans la remettre en attente.
	 * Toute autre déclaration sous la même clé est refusée (`keyConflict`). Au-delà de
	 * SellingSetting::MARKET_DEVICE_SET_ASIDE_DECLARED déclarations en attente de la personne sur le marché, la
	 * déclaration est refusée (`declaredLimit`) et reste sur le téléphone.
	 *
	 * Verrous : le marché, qui range les déclarations d'une personne l'une derrière l'autre pour le plafond, puis la
	 * chaîne, l'ordre de la reprise (MarketLib::resume()).
	 */
	public static function createDeclared(MarketDeviceSetAside $e): void {

		$e->expects(['structure', 'market', 'marketDevice', 'key', 'content', 'reason', 'user']);

		$e['sequence'] = NULL;
		$e['sha256'] = self::getSha256($e['content']);

		// sign() se connecte sous la transaction, où la base de la structure ne se migre pas
		\structure\StructureLib::connectDatabase($e['structure']);

		MarketDeviceSetAside::model()->beginTransaction();

		try {

			Sale::model()
				->select('id')
				->whereId($e['market'])
				->getForUpdate();

			$eMarketDeviceSetAsideSent = MarketDeviceSetAside::model()
				->select(MarketDeviceSetAside::getSelection())
				->whereKey($e['key'])
				->get();

			// Les deux sorties suivantes n'ont rien écrit : commit() ne fait que rendre le verrou du marché
			if($eMarketDeviceSetAsideSent->notEmpty()) {

				MarketDeviceSetAside::model()->commit();

				if(
					$eMarketDeviceSetAsideSent['structure']->is($e['structure']) and
					$eMarketDeviceSetAsideSent['user']->is($e['user']) and
					$eMarketDeviceSetAsideSent['sha256'] === $e['sha256']
				) {
					$e->merge($eMarketDeviceSetAsideSent);
					$e['replayed'] = TRUE;
				} else {
					MarketDeviceSetAside::fail('keyConflict');
				}

				return;

			}

			if(
				MarketDeviceSetAside::model()
					->whereMarket($e['market'])
					->whereUser($e['user'])
					->whereReason('IN', MarketDeviceSetAside::DECLARED)
					->whereStatus(MarketDeviceSetAside::WAITING)
					->count() >= SellingSetting::MARKET_DEVICE_SET_ASIDE_DECLARED
			) {
				MarketDeviceSetAside::model()->commit();
				MarketDeviceSetAside::fail('declaredLimit');
				return;
			}

			// L'heure de réception est signée : elle se lit avant l'insertion, que le défaut NOW() laisserait sans valeur sur l'élément
			$e['createdAt'] = MarketDeviceSetAside::model()->now();

			// Le verrou ne tient qu'un marché : la même clé envoyée au même instant sur un autre marché n'est arrêtée que
			// par l'unicité de key, et son contenu, qui nomme son marché, n'est jamais celui-ci. L'insertion refusée n'a
			// rien écrit, commit() rend le verrou comme aux deux sorties précédentes
			try {
				parent::create($e);
			} catch(\DuplicateException) {
				MarketDeviceSetAside::model()->commit();
				MarketDeviceSetAside::fail('keyConflict');
				return;
			}

			\securing\SignatureLib::sign($e['structure'], \securing\Signature::MARKET_DEVICE_SET_ASIDE, $e['id'], self::getSignatureData($e));

			MarketDeviceSetAside::model()->commit();

		} catch(\Throwable $exception) {

			MarketDeviceSetAside::model()->rollBack();

			throw $exception;

		}

		$e['replayed'] = FALSE;

		// Après le commit, pour la même raison que create()
		NotificationLib::marketDeviceSetAside($e['structure'], $e['market']);

	}

	/** La déclaration de la structure sous la clé tirée par le téléphone, ou une mise de côté vide. */
	public static function getDeclaredByKey(\structure\Structure $eStructure, string $key): MarketDeviceSetAside {

		return MarketDeviceSetAside::model()
			->select(MarketDeviceSetAside::getSelection())
			->whereStructure($eStructure)
			->whereKey($key)
			->get();

	}

	/**
	 * La vente que le téléphone avait déclarée sans sceau vient d'être reçue sous un poste (MarketLib::createFromMarket(),
	 * `unsealedKey`) : la déclaration, encore en attente sous son verrou, est ajoutée au marché par cette vente, au nom
	 * du vendeur. Rend FALSE si elle a été ajoutée ou laissée hors du marché pendant l'envoi : la vente reçue
	 * compterait deux fois, et l'appelant la met de côté.
	 *
	 * Sous la transaction de l'appelant, qui tient le poste et le marché.
	 */
	public static function resumeDeclared(MarketDeviceSetAside $e, Sale $eSale, \user\User $eUser): bool {

		$eMarketDeviceSetAsideLocked = self::lock($e);

		if($eMarketDeviceSetAsideLocked->isWaiting() === FALSE) {
			return FALSE;
		}

		self::handle($eMarketDeviceSetAsideLocked, MarketDeviceSetAside::RESUMED, $eSale, $eUser);

		return TRUE;

	}

	/**
	 * Le téléphone dit avoir refait autrement la vente qu'il avait déclarée : en attente, elle est laissée hors du marché
	 * à son nom. Déjà laissée hors du marché, rien ne change ; déjà ajoutée au marché, la vente y est, et le refus le dit
	 * (`declaredResumed`). L'état se juge sur la ligne verrouillée, comme dismiss().
	 *
	 * Verrous : la déclaration, puis la chaîne.
	 */
	public static function dismissDeclared(MarketDeviceSetAside $e, \user\User $eUser): void {

		$e->expects(['id', 'structure', 'user']);

		// Seul le téléphone qui a déclaré la vente sait qu'il l'a refaite, comme seul il peut la citer en unsealedKey
		if($e['user']->is($eUser) === FALSE) {
			MarketDeviceSetAside::fail('declaredOwner');
			return;
		}

		// sign() se connecte sous la transaction, où la base de la structure ne se migre pas
		\structure\StructureLib::connectDatabase($e['structure']);

		MarketDeviceSetAside::model()->beginTransaction();

		try {

			$eMarketDeviceSetAsideLocked = self::lock($e);

			if($eMarketDeviceSetAsideLocked->isWaiting()) {
				self::handle($eMarketDeviceSetAsideLocked, MarketDeviceSetAside::DISMISSED, new Sale(), $eUser);
			} else if($eMarketDeviceSetAsideLocked['status'] === MarketDeviceSetAside::RESUMED) {
				MarketDeviceSetAside::fail('declaredResumed');
			}

			MarketDeviceSetAside::model()->commit();

		} catch(\Throwable $exception) {

			MarketDeviceSetAside::model()->rollBack();

			throw $exception;

		}

		$e->merge($eMarketDeviceSetAsideLocked);

	}

	/**
	 * Laisse hors du marché les ventes mises de côté des marchés que le lot `$cSale` vient d'annuler. Un marché dont
	 * l'annulation a été refusée n'est pas annulé en base, et dismissByMarket() n'y écrit rien.
	 */
	public static function dismissCanceled(\Collection $cSale): void {

		foreach($cSale as $eSale) {

			if($eSale->isMarket()) {
				self::dismissByMarket($eSale);
			}

		}

	}

	/**
	 * Laisse hors du marché `$eSaleMarket`, s'il est annulé, celles de ses ventes mises de côté en attente, au sceau
	 * valide, qui ne sont payées que par carte (isPaidByCardsOnly()), comme dismiss() le fait d'une seule, et rend les
	 * ids écartés : un marché annulé ne reprend plus de vente, et la carte d'une vente écartée reste aux cartes à
	 * vérifier, seule à dire le paiement (`\payment\TerminalLib::getCardsUnpaid()`). Une vente payée autrement attend
	 * son gérant : l'écarter ferait sortir des totaux un paiement que rien d'autre ne montre.
	 *
	 * Personne ne signe l'écartement (`handledBy` vide) : il suit de l'annulation, que peut faire un vendeur, et non
	 * d'une décision de gérant. L'annulation garde son auteur dans son propre journal.
	 *
	 * Une vente déjà reprise ou écartée depuis la lecture se juge sous son verrou et se laisse telle quelle, sans
	 * refus : l'appelant a fini son geste, l'annulation ou la réception, et rien ne lui reste à dire. L'état du marché
	 * se relit aussi sous ce verrou : une remise en vente validée entre-temps rétablit les ventes que l'annulation a
	 * écartées (restoreByMarket()), et celle qui passe ensuite sous le même verrou ne doit plus l'écarter.
	 *
	 * Verrous : la mise de côté, puis la chaîne, comme dismiss(), une transaction par vente. sign() garde la chaîne
	 * jusqu'à la fin de la transaction la plus externe, et une seule transaction verrouillerait la vente suivante sous
	 * la chaîne, dans l'ordre inverse de dismiss(). Le marché ne se verrouille pas : la reprise prend la chaîne avant
	 * lui (MarketLib::resume()), et le prendre ici avant la chaîne croiserait son ordre.
	 */
	public static function dismissByMarket(Sale $eSaleMarket): array {

		$eSaleMarket->expects(['id', 'structure']);

		// Lu une première fois avant tout verrou : un marché qui vend, cas de presque toutes les réceptions, ne
		// verrouille aucune de ses ventes en attente
		if(self::getMarketStatus($eSaleMarket) !== Sale::CANCELED) {
			return [];
		}

		$cMarketDeviceSetAside = MarketDeviceSetAside::model()
			->select('id')
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->whereStatus(MarketDeviceSetAside::WAITING)
			->sort(['id' => SORT_ASC])
			->getCollection();

		if($cMarketDeviceSetAside->empty()) {
			return [];
		}

		// sign() se connecte sous la transaction, où la base de la structure ne se migre pas
		\structure\StructureLib::connectDatabase($eSaleMarket['structure']);

		$dismissed = [];

		foreach($cMarketDeviceSetAside as $eMarketDeviceSetAside) {

			MarketDeviceSetAside::model()->beginTransaction();

			try {

				$eMarketDeviceSetAsideLocked = self::lock($eMarketDeviceSetAside);

				// Un sceau faux ne prouve pas que la vente vienne du poste : elle attend que le gérant en juge
				if(
					$eMarketDeviceSetAsideLocked->acceptDismiss() and
					$eMarketDeviceSetAsideLocked['reason'] !== MarketDeviceSetAside::SEAL_INVALID and
					self::getMarketStatus($eSaleMarket) === Sale::CANCELED and
					self::isPaidByCardsOnly($eMarketDeviceSetAsideLocked)
				) {
					self::handle($eMarketDeviceSetAsideLocked, MarketDeviceSetAside::DISMISSED, new Sale(), new \user\User());
					$dismissed[] = $eMarketDeviceSetAsideLocked['id'];
				}

				MarketDeviceSetAside::model()->commit();

			} catch(\Throwable $exception) {

				MarketDeviceSetAside::model()->rollBack();

				throw $exception;

			}

		}

		return $dismissed;

	}

	/**
	 * Rétablit les ventes mises de côté que l'annulation a laissées hors des marchés du lot `$cSale`, quand ils
	 * vendent de nouveau (restoreByMarket()).
	 */
	public static function restoreCanceled(\Collection $cSale): void {

		foreach($cSale as $eSale) {

			if($eSale->isMarket()) {
				self::restoreByMarket($eSale);
			}

		}

	}

	/**
	 * Remet en attente les ventes mises de côté que l'annulation de `$eSaleMarket` a laissées hors du marché, quand il
	 * vend de nouveau : une annulation se défait par une remise en vente, souvent dans l'heure, et ses ventes payées
	 * par carte se reprennent alors comme avant elle. Seule l'annulation écarte sans gérant (`handledBy` vide,
	 * dismissByMarket()) ; une vente écartée à la main garde la décision de son gérant. Rend les ids rétablis.
	 *
	 * Pas avant l'ouverture : la carte d'une vente qui attend ne quitte les cartes à vérifier que si la vente se
	 * reprend, sur un marché qui vend (`\payment\TerminalLib::getCardsUnpaid()`). Rétablie sur un marché confirmé
	 * ou en brouillon, la vente et sa carte diraient deux fois le même paiement ; écartée, la carte le dit seule.
	 *
	 * Une vente ne se rétablit que si sa carte est encore libre, au sens où l'annulation l'a jugée
	 * (isPaidByCardsOnly()) : vérifiée, rattachée à une vente, ou scellée depuis par une autre mise de côté, elle dit
	 * déjà le paiement ailleurs, et la vente reste hors du marché. Son maillon signé à l'annulation, sans auteur, le
	 * dit avec l'état de la carte.
	 *
	 * Le marché se lit sur la base et non sur le lot, et se relit sous le verrou de chaque vente, comme
	 * dismissByMarket() le fait de son côté : une annulation validée entre-temps garde ses ventes hors du marché.
	 *
	 * Verrous : la mise de côté, puis la chaîne, comme dismiss(), une transaction par vente.
	 */
	public static function restoreByMarket(Sale $eSaleMarket): array {

		$eSaleMarket->expects(['id', 'structure']);

		if(self::getMarketStatus($eSaleMarket) !== Sale::SELLING) {
			return [];
		}

		$cMarketDeviceSetAside = MarketDeviceSetAside::model()
			->select('id')
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->whereStatus(MarketDeviceSetAside::DISMISSED)
			->whereHandledBy(NULL)
			->sort(['id' => SORT_ASC])
			->getCollection();

		if($cMarketDeviceSetAside->empty()) {
			return [];
		}

		// sign() se connecte sous la transaction, où la base de la structure ne se migre pas
		\structure\StructureLib::connectDatabase($eSaleMarket['structure']);

		$restored = [];

		foreach($cMarketDeviceSetAside as $eMarketDeviceSetAside) {

			MarketDeviceSetAside::model()->beginTransaction();

			try {

				$eMarketDeviceSetAsideLocked = self::lock($eMarketDeviceSetAside);

				if(
					$eMarketDeviceSetAsideLocked['status'] === MarketDeviceSetAside::DISMISSED and
					$eMarketDeviceSetAsideLocked['handledBy']->empty() and
					self::getMarketStatus($eSaleMarket) === Sale::SELLING and
					self::isPaidByCardsOnly($eMarketDeviceSetAsideLocked)
				) {
					self::handle($eMarketDeviceSetAsideLocked, MarketDeviceSetAside::WAITING, new Sale(), new \user\User());
					$restored[] = $eMarketDeviceSetAsideLocked['id'];
				}

				MarketDeviceSetAside::model()->commit();

			} catch(\Throwable $exception) {

				MarketDeviceSetAside::model()->rollBack();

				throw $exception;

			}

		}

		// Après les commits, pour la même raison que create() : la vente rétablie attend de nouveau un gérant
		if($restored !== []) {
			NotificationLib::marketDeviceSetAside($eSaleMarket['structure'], $eSaleMarket);
		}

		return $restored;

	}

	private static function getMarketStatus(Sale $eSaleMarket): string {

		return Sale::model()
			->whereId($eSaleMarket['id'])
			->getValue('preparationStatus');

	}

	/**
	 * Une vente mise de côté dont chaque règlement est une carte que son propre poste a envoyée au TPE, au
	 * montant du règlement, encaissée ou peut-être encaissée, sans vente et non vérifiée, sur un poste rendu ou clos :
	 * c'est la carte que les cartes à vérifier montrent (`\payment\TerminalLib::getCardsUnpaid()`), et elle seule
	 * dit alors le paiement. La carte se lit en base, et non sur la forme scellée : un vendeur qui scellerait l'id
	 * d'une carte d'un autre poste, un id inventé, ou une vraie carte de 3 € sur une vente de 50 € ferait sinon sortir
	 * sa vente sans gérant, et le paiement qu'elle porte avec. Pour la même raison, une carte qu'une autre mise de côté
	 * du marché scelle aussi laisse les deux attendre : une seule ligne de cartes à vérifier ne dit pas deux paiements.
	 */
	private static function isPaidByCardsOnly(MarketDeviceSetAside $e): bool {

		$e->expects(['structure', 'market', 'marketDevice', 'content']);

		$checkouts = MarketDeviceLib::getCheckouts($e['content']);

		if(
			$checkouts === [] or
			count($checkouts) !== count($e['content']['payments'])
		) {
			return FALSE;
		}

		$eMarketDevice = MarketDevice::model()
			->select(['id', 'structure', 'status', 'closedAt'])
			->whereId($e['marketDevice'])
			->whereStructure($e['structure'])
			->get();

		// Un poste qui peut encore envoyer sa vente ne laisse pas sa carte dire seule le paiement
		if(
			$eMarketDevice->empty() or
			($eMarketDevice['status'] !== MarketDevice::RETURNED and $eMarketDevice['closedAt'] === NULL)
		) {
			return FALSE;
		}

		$amounts = \payment\TerminalLib::getCardsUnsettled($eMarketDevice, $checkouts);

		foreach($e['content']['payments'] as $payment) {

			if(
				array_key_exists($payment['checkout'], $amounts) === FALSE or
				round($amounts[$payment['checkout']], 2) !== round($payment['amount'] / 100, 2)
			) {
				return FALSE;
			}

		}

		$cMarketDeviceSetAsideOther = MarketDeviceSetAside::model()
			->select('content')
			->whereStructure($e['structure'])
			->whereMarket($e['market'])
			->whereId('!=', $e['id'])
			->getCollection();

		foreach($cMarketDeviceSetAsideOther as $eMarketDeviceSetAsideOther) {

			if(array_intersect($checkouts, MarketDeviceLib::getCheckouts($eMarketDeviceSetAsideOther['content'])) !== []) {
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * Les ventes que des téléphones ont déclarées sur le marché sans citer de poste, celles dont le serveur n'a jamais
	 * reçu le poste (MarketDeviceSetAside::SERVICE_UNANSWERED) comprises : ni les postes du marché ni leurs envois ne les
	 * comptent.
	 */
	public static function countWithoutDeviceByMarket(Sale $eSaleMarket): int {

		return MarketDeviceSetAside::model()
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->whereMarketDevice(NULL)
			->count();

	}

	/**
	 * Les ventes mises de côté du marché que personne n'a encore ni reprises ni écartées, la plus récente d'abord, avec
	 * ce qu'il faut pour juger la reprise (acceptResume()), le montant encaissé de chacune (getAmount()), et la vente
	 * du même poste qui compte déjà sa carte (`eSaleTaken`, vide sinon), dont la reprise sera refusée.
	 */
	public static function getWaitingByMarket(Sale $eSaleMarket): \Collection {

		$cMarketDeviceSetAside = MarketDeviceSetAside::model()
			->select([
				'id', 'structure', 'marketDevice' => ['createdAt'], 'sequence', 'reason', 'content', 'status', 'createdAt',
				'market' => ['profile', 'preparationStatus'],
				'user' => ['firstName', 'lastName', 'vignette', 'status']
			])
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->whereStatus(MarketDeviceSetAside::WAITING)
			->sort(['id' => SORT_DESC])
			->getCollection(index: 'id');

		foreach($cMarketDeviceSetAside as $eMarketDeviceSetAside) {
			$eMarketDeviceSetAside['amount'] = self::getAmount($eMarketDeviceSetAside['content']);
		}

		\payment\TerminalLib::applySaleTaken($cMarketDeviceSetAside);

		self::applyRecordedAtClose($cMarketDeviceSetAside);
		self::applySubstitutes($cMarketDeviceSetAside);
		self::applyCheckoutLost($cMarketDeviceSetAside);

		return $cMarketDeviceSetAside;

	}

	/**
	 * Pose sur chaque mise de côté `checkoutLost`, vrai quand la vente attend une réponse de SumUp (CARD_UNREADABLE) sur
	 * une carte qui n'a pas reçu d'identifiant : SumUp ne la rendra jamais, et l'ajout au marché comme le rattachement
	 * se refusent (MarketLib::resumeFromMarket(), `\payment\TerminalLib::readSealed()`). Il ne reste au
	 * gérant qu'à la laisser hors du marché.
	 */
	private static function applyCheckoutLost(\Collection $cMarketDeviceSetAside): void {

		foreach($cMarketDeviceSetAside as $eMarketDeviceSetAside) {

			// Une vente déclarée sans poste n'a pas de carte (MarketDeviceLib::buildDeclaredContent())
			if($eMarketDeviceSetAside['reason'] !== MarketDeviceSetAside::CARD_UNREADABLE) {
				$eMarketDeviceSetAside['checkoutLost'] = FALSE;
				continue;
			}

			$eMarketDevice = new MarketDevice([
				'id' => $eMarketDeviceSetAside['marketDevice']['id'],
				'structure' => $eMarketDeviceSetAside['structure'],
			]);

			$eMarketDeviceSetAside['checkoutLost'] = MarketLib::hasCheckoutWithoutTransaction($eMarketDevice, MarketDeviceLib::getCheckouts($eMarketDeviceSetAside['content']));

		}

	}

	/**
	 * Une carte libre du poste peut remplacer celle que la mise de côté `$eMarketDeviceSetAside` a scellée, comme la
	 * page des postes le propose (applySubstitutes(), qui pose ses propriétés sur l'élément).
	 */
	public static function hasSubstitutes(MarketDeviceSetAside $eMarketDeviceSetAside): bool {

		self::applySubstitutes(new \Collection([$eMarketDeviceSetAside]));

		return ($eMarketDeviceSetAside['cardsSubstitute'] !== []);

	}

	/**
	 * Pose sur chaque mise de côté la carte qu'elle a scellée sans être payée (`cardSealed`, NULL sinon) et les
	 * cartes libres de son poste qui peuvent la remplacer (`cardsSubstitute`, indexées par id), que le gérant choisit
	 * (lot carte-libre) : au montant de la carte scellée au centime, créées entre la prise du service et la carte
	 * scellée (MarketLib::getMarketDeviceCheckoutWindow()). Seule une vente que l'on peut reprendre sur une autre carte
	 * (acceptResumeWithCheckouts()) et qui ne scelle qu'une carte en a : le gérant ne choisit qu'un envoi à la fois.
	 * `queueOpen` dit que le poste peut encore envoyer la vente qu'une de ces cartes attendrait, la reprise attend
	 * alors (MarketLib::isMarketDeviceQueueEmpty()). La reprise rejuge tout (MarketLib::resumeFromMarketWithCheckout()).
	 */
	private static function applySubstitutes(\Collection $cMarketDeviceSetAside): void {

		$cMarketDevice = MarketDevice::model()
			->select(['id', 'structure', 'status', 'sequence', 'pending', 'createdAt'])
			->whereId('IN', $cMarketDeviceSetAside->getColumnCollection('marketDevice')->getIds())
			->getCollection(index: 'id');

		$cardsFreeByDevice = [];

		foreach($cMarketDeviceSetAside as $eMarketDeviceSetAside) {

			$eMarketDeviceSetAside['cardSealed'] = NULL;
			$eMarketDeviceSetAside['cardsSubstitute'] = [];
			$eMarketDeviceSetAside['queueOpen'] = FALSE;

			$positions = MarketDeviceLib::getCheckoutPositions($eMarketDeviceSetAside['content']);

			if(
				$eMarketDeviceSetAside->acceptResumeWithCheckouts() === FALSE or
				self::isHeaderOnly($eMarketDeviceSetAside['content']) or
				count($positions) !== 1
			) {
				continue;
			}

			$eMarketDevice = $cMarketDevice[$eMarketDeviceSetAside['marketDevice']['id']];
			$payment = $eMarketDeviceSetAside['content']['payments'][$positions[0]];

			$cardSealed = \payment\TerminalLib::getCard($eMarketDevice, $payment['checkout']);
			$window = MarketLib::getMarketDeviceCheckoutWindow($eMarketDevice, $eMarketDeviceSetAside);

			// Une fenêtre se lit sur chaque carte scellée : une carte absente la rend NULL
			if(
				$window === NULL or
				$cardSealed['successful'] or
				$cardSealed['payment'] or
				$cardSealed['sale']->notEmpty()
			) {
				continue;
			}

			$cardsFreeByDevice[$eMarketDevice['id']] ??= \payment\TerminalLib::getCardsFreeByMarketDevice($eMarketDevice);

			$eMarketDeviceSetAside['cardSealed'] = $cardSealed;
			$eMarketDeviceSetAside['cardsSubstitute'] = array_filter($cardsFreeByDevice[$eMarketDevice['id']], fn(array $card): bool => (
				(int)round($card['amount'] * 100) === $payment['amount'] and
				$card['createdAt'] < $window[1]
			));
			$eMarketDeviceSetAside['queueOpen'] = (MarketLib::isMarketDeviceQueueEmpty($eMarketDevice, $eMarketDeviceSetAside['sequence']) === FALSE);

		}

	}

	/**
	 * Pose sur chaque mise de côté `recordedAtClose`, vrai quand la vente qui compte déjà sa carte (`eSaleTaken`) a été
	 * enregistrée depuis le panneau de clôture, à partir de la copie de la même vente (MarketLib::recordFromMarketDeviceDraft()) :
	 * les deux ventes sont la même, et la carte n'est pas comptée deux fois.
	 */
	private static function applyRecordedAtClose(\Collection $cMarketDeviceSetAside): void {

		$cSaleTaken = new \Collection();

		foreach($cMarketDeviceSetAside as $eMarketDeviceSetAside) {

			if($eMarketDeviceSetAside['eSaleTaken']->notEmpty()) {
				$cSaleTaken[$eMarketDeviceSetAside['eSaleTaken']['id']] = $eMarketDeviceSetAside['eSaleTaken'];
			}

		}

		$salesRecorded = HistoryLib::getSalesRecordedAtClose($cSaleTaken);

		foreach($cMarketDeviceSetAside as $eMarketDeviceSetAside) {

			$eMarketDeviceSetAside['recordedAtClose'] = (
				$eMarketDeviceSetAside['eSaleTaken']->notEmpty() and
				in_array($eMarketDeviceSetAside['eSaleTaken']['id'], $salesRecorded)
			);

		}

	}

	/**
	 * Ce que la vente a encaissé, la somme de ses règlements, en euros. Une mise de côté d'avant le lot L2b ne garde
	 * que l'en-tête de la vente (isHeaderOnly()) : rien ne dit alors son montant. Une vente déclarée sans sceau dit le
	 * total que le vendeur a vu, qu'elle porte même sans règlement.
	 */
	public static function getAmount(array $content): ?float {

		if(self::isHeaderOnly($content)) {
			return NULL;
		}

		if(MarketDeviceLib::isDeclared($content)) {
			return $content['total'] / 100;
		}

		return array_sum(array_column($content['payments'], 'amount')) / 100;

	}

	/**
	 * Le premier envoi mis de côté sous ce numéro. Un numéro peut l'être plusieurs fois, quand l'appareil le
	 * renvoie avec un autre contenu.
	 */
	public static function getBySequence(MarketDevice $eMarketDevice, int $sequence): MarketDeviceSetAside {

		return MarketDeviceSetAside::model()
			->select(MarketDeviceSetAside::getSelection())
			->whereMarketDevice($eMarketDevice)
			->whereSequence($sequence)
			->sort(['id' => SORT_ASC])
			->get();

	}

	/** Tous les envois mis de côté sous ce numéro, dans leur ordre d'arrivée. */
	public static function getAllBySequence(MarketDevice $eMarketDevice, int $sequence): \Collection {

		return MarketDeviceSetAside::model()
			->select(MarketDeviceSetAside::getSelection())
			->whereMarketDevice($eMarketDevice)
			->whereSequence($sequence)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les mises de côté reprises du poste, par numéro de l'appareil, empreinte et vente née de la reprise : l'appareil y
	 * retrouve celles de ses ventes que la liste du serveur porte désormais, et ne les compte plus comme mises de côté.
	 * Un même numéro peut porter plusieurs mises de côté (SEQUENCE_REUSED), d'où l'empreinte, par laquelle l'appareil
	 * reconnait la sienne. Une vente déclarée sans sceau n'a pas de numéro et n'en fait pas partie.
	 */
	public static function getResumedByMarketDevice(MarketDevice $eMarketDevice): array {

		return MarketDeviceSetAside::model()
			->select(['sequence', 'sha256', 'sale'])
			->whereMarketDevice($eMarketDevice)
			->whereSequence('!=', NULL)
			->whereStatus(MarketDeviceSetAside::RESUMED)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->makeArray(fn(MarketDeviceSetAside $eMarketDeviceSetAside) => [
				'sequence' => $eMarketDeviceSetAside['sequence'],
				'sha256' => $eMarketDeviceSetAside['sha256'],
				'sale' => $eMarketDeviceSetAside['sale']['id'],
			]);

	}

	/**
	 * La mise de côté dont la reprise a fait naitre la vente `$eSale`, ou une mise de côté vide. Elle garde le numéro
	 * que l'appareil a imprimé sur le ticket remis au client, que la vente reprise n'a pas (MarketLib::resumeFromMarket()).
	 * Une vente déclarée sans sceau n'a pas de numéro : sa reprise rend une mise de côté vide.
	 * La lecture passe par le poste, premier champ de l'index unique de la table.
	 */
	public static function getBySale(Sale $eSale): MarketDeviceSetAside {

		$eSale->expects(['marketDevice', 'marketSequence']);

		if($eSale['marketDevice']->empty() or $eSale['marketSequence'] !== NULL) {
			return new MarketDeviceSetAside();
		}

		return MarketDeviceSetAside::model()
			->select(['sequence', 'createdAt'])
			->whereMarketDevice($eSale['marketDevice'])
			->whereSequence('!=', NULL)
			->whereSale($eSale)
			->whereStatus(MarketDeviceSetAside::RESUMED)
			->get();

	}

	/**
	 * Le ticket de la vente mise de côté est sorti sur l'appareil (chantier caisse, lot L5a). Une mise de côté reprise
	 * rend la vente née de la reprise, que l'appelant ferme ; sinon la mise de côté garde le drapeau, et la reprise
	 * qui viendra fera naitre la vente fermée. Le drapeau ne repasse jamais à faux, et il n'entre pas dans la donnée
	 * signée : la mise de côté reste celle que l'appareil a envoyée.
	 *
	 * L'état se juge sur la ligne verrouillée, celle que la reprise verrouille aussi (MarketLib::resumeFromMarket()) :
	 * une reprise validée pendant l'attente rend sa vente, une reprise qui attend lit le drapeau posé.
	 */
	public static function ticket(MarketDeviceSetAside $e): Sale {

		$e->expects(['id']);

		MarketDeviceSetAside::model()->beginTransaction();

		try {

			$eMarketDeviceSetAsideLocked = self::lock($e);

			if($eMarketDeviceSetAsideLocked['status'] === MarketDeviceSetAside::RESUMED) {
				$eSaleResumed = $eMarketDeviceSetAsideLocked['sale'];
			} else {

				$eSaleResumed = new Sale();

				$eMarketDeviceSetAsideLocked['ticket'] = TRUE;

				MarketDeviceSetAside::model()
					->select(['ticket'])
					->whereTicket(FALSE)
					->update($eMarketDeviceSetAsideLocked);

			}

			MarketDeviceSetAside::model()->commit();

		} catch(\Throwable $exception) {

			MarketDeviceSetAside::model()->rollBack();

			throw $exception;

		}

		$e->merge($eMarketDeviceSetAsideLocked);

		return $eSaleResumed;

	}

	/**
	 * Écarte un envoi mis de côté, sur tout marché et quel que soit son motif : la vente reste gardée et signée,
	 * hors des totaux, et le gérant dit qu'elle n'y entrera pas. L'état se juge sur la ligne verrouillée, une reprise
	 * ou un autre écartement ayant pu être validés depuis la lecture de l'appelant.
	 *
	 * Verrous : la mise de côté, puis la chaîne.
	 */
	public static function dismiss(MarketDeviceSetAside $e, \user\User $eUser): void {

		$e->expects(['id', 'structure']);

		// sign() se connecte sous la transaction, où la base de la structure ne se migre pas
		\structure\StructureLib::connectDatabase($e['structure']);

		MarketDeviceSetAside::model()->beginTransaction();

		try {

			$eMarketDeviceSetAsideLocked = self::lock($e);

			// Rien n'est écrit : commit() ne fait que rendre le verrou de la mise de côté
			if($eMarketDeviceSetAsideLocked->acceptDismiss() === FALSE) {
				MarketDeviceSetAside::model()->commit();
				MarketDeviceSetAside::fail('handled');
				return;
			}

			self::handle($eMarketDeviceSetAsideLocked, MarketDeviceSetAside::DISMISSED, new Sale(), $eUser);

			MarketDeviceSetAside::model()->commit();

		} catch(\Throwable $exception) {

			MarketDeviceSetAside::model()->rollBack();

			throw $exception;

		}

		$e->merge($eMarketDeviceSetAsideLocked);

		// Les cartes que gardait la vente écartée entrent aux cartes à vérifier : aucune reprise ne les rattachera plus
		if(MarketDeviceLib::getCheckouts($eMarketDeviceSetAsideLocked['content']) !== []) {
			MarketDeviceLib::notifyCards(new Sale(['id' => $eMarketDeviceSetAsideLocked['market']['id'], 'structure' => $e['structure']]));
		}

	}

	/**
	 * Verrouille la mise de côté jusqu'à la fin de la transaction de l'appelant, et la rend telle qu'elle est à cet
	 * instant. Une reprise tient déjà le marché quand elle arrive ici (MarketLib::resumeFromMarket()) : aucun
	 * chemin ne prend la mise de côté avant le marché.
	 */
	public static function lock(MarketDeviceSetAside $e): MarketDeviceSetAside {

		return MarketDeviceSetAside::model()
			->select(MarketDeviceSetAside::getSelection())
			->whereId($e)
			->getForUpdate();

	}

	/**
	 * Pose l'issue d'une mise de côté que l'appelant tient sous son verrou (lock()) et dont il a jugé l'état, avec
	 * la vente née de la reprise et le gérant qui l'a décidée, et la signe en maillon neuf. Le gérant est reçu, et
	 * non lu sur la connexion : il entre dans la donnée signée. Une mise de côté remise en attente (restoreByMarket())
	 * n'a plus d'issue, ni heure ni gérant.
	 */
	public static function handle(MarketDeviceSetAside $e, string $status, Sale $eSale, \user\User $eUser): void {

		$e['status'] = $status;
		$e['sale'] = $eSale;
		$e['handledAt'] = match($status) {
			MarketDeviceSetAside::WAITING => NULL,
			MarketDeviceSetAside::RESUMED, MarketDeviceSetAside::DISMISSED => MarketDeviceSetAside::model()->now(),
		};
		$e['handledBy'] = $eUser;

		MarketDeviceSetAside::model()
			->select(['status', 'sale', 'handledAt', 'handledBy'])
			->update($e);

		\securing\SignatureLib::sign($e['structure'], \securing\Signature::MARKET_DEVICE_SET_ASIDE, $e['id'], self::getSignatureData($e));

	}

	/**
	 * La donnée signée d'un envoi mis de côté. Son contenu ne change jamais ; son issue, reprise ou écartement,
	 * n'entre que posée, et la donnée d'une mise de côté en attente reste celle qu'elle a signée à sa création.
	 */
	public static function getSignatureData(MarketDeviceSetAside $e): array {

		$e->expects(['id', 'market', 'marketDevice', 'sequence', 'reason', 'sha256', 'user', 'createdAt', 'status', 'sale', 'handledAt', 'handledBy']);

		$data = [
			'id' => $e['id'],
			'market' => $e['market']['id'],
			'marketDevice' => $e['marketDevice']->empty() ? NULL : $e['marketDevice']['id'],
			'sequence' => $e['sequence'],
			'reason' => $e['reason'],
			'sha256' => $e['sha256'],
			'user' => $e['user']['id'],
			'createdAt' => $e['createdAt'],
		];

		if($e['status'] !== MarketDeviceSetAside::WAITING) {
			$data['status'] = $e['status'];
			$data['sale'] = $e['sale']->empty() ? NULL : $e['sale']['id'];
			$data['handledAt'] = $e['handledAt'];
			$data['handledBy'] = $e['handledBy']->empty() ? NULL : $e['handledBy']['id'];
		}

		return $data;

	}

	/**
	 * Rend les envois mis de côté de la structure dont la signature ne se recalcule pas, ou dont le contenu ne
	 * rend plus l'empreinte signée, par id. La chaîne elle-même se contrôle par
	 * \securing\SignatureControlLib::controlHmac(), source MARKET_DEVICE_SET_ASIDE.
	 */
	public static function controlSignatures(\structure\Structure $eStructure): array {

		$cMarketDeviceSetAside = MarketDeviceSetAside::model()
			->select(MarketDeviceSetAside::getSelection())
			->whereStructure($eStructure)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$anomalies = [];

		foreach($cMarketDeviceSetAside as $eMarketDeviceSetAside) {

			if(
				(
					self::isHeaderOnly($eMarketDeviceSetAside['content']) === FALSE and
					MarketDeviceLib::isCanonical($eMarketDeviceSetAside['content']) === FALSE
				) or
				self::getSha256($eMarketDeviceSetAside['content']) !== $eMarketDeviceSetAside['sha256']
			) {
				$anomalies[$eMarketDeviceSetAside['id']] = 'content does not match sha256';
				continue;
			}

			$anomaly = MarketDeviceLib::controlSignature($eStructure, \securing\Signature::MARKET_DEVICE_SET_ASIDE, $eMarketDeviceSetAside['id'], self::getSignatureData($eMarketDeviceSetAside));

			if($anomaly !== NULL) {
				$anomalies[$eMarketDeviceSetAside['id']] = $anomaly;
			}

		}

		return $anomalies;

	}

}
?>
