<?php
namespace shop;

class ShareLib extends ShareCrud {

	private static array $cacheList = [];
	private static array $cacheMatch = [];

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {

		return fn(Share $e) => ShareLib::getPropertiesUpdateBySelf($e->isSelf());

	}

	/**
	 * Ce que chacun modifie sur une participation : le producteur le moyen de règlement qui lui
	 * revient, l'animateur le libellé sous lequel il le présente. Les deux appelants ne posent pas la
	 * même question pour savoir de quel côté ils sont (les droits du membre connecté sur l'écran, la
	 * structure du jeton pour l'API, qui n'a pas de membre), mais la règle qui en découle est une
	 * seule et tient ici.
	 */
	public static function getPropertiesUpdateBySelf(bool $isSelf): array {

		if($isSelf) {
			return ['paymentMethod'];
		} else {
			return ['label'];
		}

	}

	public static function getByShop(Shop $eShop): \Collection {

		self::$cacheList[$eShop['id']] ??= Share::model()
			->select(Share::getSelection())
			->whereShop($eShop)
			->sort(['position' => SORT_ASC])
			->getCollection(index: 'structure');

		return self::$cacheList[$eShop['id']];

	}

	/**
	 * Les identifiants des structures qui participent à la boutique, toutes participations comprises : l'appelant
	 * répond de la boutique qu'il passe.
	 *
	 * @return int[]
	 */
	public static function getStructureIdsByShop(Shop $eShop): array {

		$cShare = Share::model()
			->select(['structure'])
			->whereShop($eShop)
			->getCollection();

		return $cShare->getColumnCollection('structure')->getIds();

	}

	/**
	 * Les structures d'une boutique que la structure ouverte tient ou où elle participe : la structure qui la tient et
	 * ses participants. Hors de la boutique, aucune : la boutique vient d'une ligne lue, et c'est la participation de la
	 * structure ouverte qui la relie à la liste, jamais l'appelant.
	 *
	 * @return int[]
	 */
	public static function getStructureIdsByShopJoined(Shop $eShop): array {

		if(\structure\Structure::hasConnected() === FALSE) {
			return [];
		}

		$eStructure = \structure\Structure::getConnected();

		if(
			$eShop['structure']->is($eStructure) === FALSE and
			self::match($eShop, $eStructure) === FALSE
		) {
			return [];
		}

		return [$eShop['structure']['id'], ...self::getStructureIdsByShop($eShop)];

	}

	/**
	 * Les participations dont la structure ne peut pas recevoir la carte de la boutique (`SharedCardLib::getShareStates()`) :
	 * compte à relier, à reconnecter, ou dont le prestataire n'a pas validé le dossier. Chacune porte cet état
	 * (`cardState`), que l'écran dit.
	 */
	public static function getUnlinkedByShop(Shop $eShop): \Collection {

		$cShare = self::getByShop($eShop);
		$states = SharedCardLib::getShareStates($cShare->getColumnCollection('structure'));

		$cShareUnlinked = new \Collection();

		foreach($cShare as $eShare) {

			$eShare['cardState'] = $states[$eShare['structure']['id']];

			if($eShare['cardState'] !== SharedCardLib::SHARE_LINKED) {
				$cShareUnlinked[$eShare['structure']['id']] = $eShare;
			}

		}

		return $cShareUnlinked;

	}

	// La carte d'une boutique collective demande au moins un producteur, et que tous puissent la recevoir
	public static function isCardLinked(Shop $eShop): bool {

		return (
			self::getByShop($eShop)->notEmpty() and
			self::getUnlinkedByShop($eShop)->empty()
		);

	}

	public static function getByStructure(\structure\Structure $eStructure): \Collection {

		return Share::model()
			->select(Share::getSelection())
			->whereStructure($eStructure)
			->getCollection();

	}

	public static function match(Shop $eShop, \structure\Structure $eStructure): bool {

		self::$cacheMatch[$eShop['id']][$eStructure['id']] ??= Share::model()
			->whereShop($eShop)
			->whereStructure($eStructure)
			->exists();

		return self::$cacheMatch[$eShop['id']][$eStructure['id']];

	}

	/**
	 * La boutique accueille-t-elle déjà autant de producteurs que le plafond (`ShopSetting::PRODUCERS_MAX`). Une
	 * invitation en attente ne compte pas : celle d'un lien peut servir à plusieurs, et ce qu'elle fait entrer se
	 * compte à son acceptation (`create()`).
	 */
	public static function isFull(Shop $eShop): bool {

		return Share::model()
			->whereShop($eShop)
			->count() >= ShopSetting::PRODUCERS_MAX;

	}

	/**
	 * La boutique est-elle pleine pour cette structure : une structure qui y participe déjà n'y prend pas de
	 * nouvelle place, et son entrée se termine sur le doublon qu'attend `ShopLib::joinShared()`.
	 */
	public static function isFullFor(Shop $eShop, \structure\Structure $eStructure): bool {

		return (
			self::isFull($eShop) and
			Share::model()
				->whereShop($eShop)
				->whereStructure($eStructure)
				->exists() === FALSE
		);

	}

	/**
	 * La ligne de la boutique, verrouillée avant le compte, range les entrées d'une même boutique l'une derrière
	 * l'autre : deux acceptations simultanées ne passent pas toutes deux le plafond, ni ne prennent la même
	 * position. Le verrou est la première lecture de la transaction qu'ouvre l'acceptation d'une invitation
	 * (`InviteLib::accept()`), et le compte qui le suit voit donc la dernière entrée validée. Sur la boutique
	 * d'une AMAP, où l'entrée suit d'autres lectures, c'est le verrou des producteurs de l'AMAP qui range les
	 * entrées (`amap\ProducerLib::isFull()`).
	 */
	public static function create(Share $e): void {

		Share::model()->beginTransaction();

		$eShopLocked = Shop::model()
			->select(['id', 'paymentCard'])
			->whereId($e['shop'])
			->getForUpdate();

		if(self::isFullFor($e['shop'], $e['structure'])) {

			Share::model()->commit();

			Share::fail('full');

			return;

		}

		$shares = Share::model()
			->whereShop($e['shop'])
			->count();

		$e['position'] = $shares + 1;

		try {
			parent::create($e);
		} catch(\DuplicateException $exception) {

			// ⚠️ `commit()` et non `rollBack()`, qui remet toute la pile à zéro et emporterait la
			// transaction d'un appelant qui nous englobe. Il n'y a rien à défaire, InnoDB annulant la
			// seule instruction que la clé dupliquée a refusée. Sans ce commit, la pile reste à un cran
			// de plus et le COMMIT de l'appelant ne part jamais.
			Share::model()->commit();

			throw $exception;

		}

		// Un producteur qui ne peut pas recevoir la carte la retire de la boutique : l'organisatrice la réactive une fois son
		// compte relié (décidé le 2026-11-17)
		if(
			$eShopLocked['paymentCard'] and
			\payment\ConnectedAccountLib::isConnectedAccount($e['structure']) === FALSE
		) {
			ShopLib::disableCardOf($eShopLocked);
		}

		Share::model()->commit();

	}

	public static function updatePositions(Shop $eShop, array $ids): void {

		$cShare = self::getByShop($eShop);
		$positions = array_flip(array_values($ids));

		if(
			count($ids) !== $cShare->count() or
			count($positions) !== count($ids) or
			array_diff($ids, $cShare->getIds()) !== []
		) {
			Share::fail('positionsIncomplete');
			return;
		}

		Share::model()->beginTransaction();

		foreach($cShare as $eShare) {

			$eShare['position'] = $positions[$eShare['id']] + 1;

			Share::model()
				->select('position')
				->update($eShare);

		}

		Share::model()->commit();

	}

	public static function delete(Share $e): void {

		Share::model()->beginTransaction();

			$eShop = $e['shop'];
			$eStructure = $e['structure'];

			$cRange = Range::model()
				->select(RangeElement::getSelection())
				->whereShop($eShop)
				->whereStructure($eStructure)
				->getCollection();

			foreach($cRange as $eRange) {
				RangeLib::dissociate($eRange, FALSE);
			}

			$cCatalog = \catalog\Catalog::model()
				->select('id')
				->whereStructure($eStructure)
				->getCollection();


			DateLib::deleteCatalogsByShop($eShop, $cCatalog);

			parent::delete($e);

			self::reorder($eShop);

			// La carte d'une boutique collective demande au moins un producteur pour la recevoir
			if(
				Share::model()
					->whereShop($eShop)
					->exists() === FALSE
			) {
				ShopLib::disableCardOf($eShop);
			}

		Share::model()->commit();

	}

	/**
	 * Retire une participation sans toucher aux catalogues qu'elle sert.
	 *
	 * `delete()` détache les catalogues du producteur de toutes les livraisons de la boutique : c'est
	 * ce qu'un producteur qui s'en va demande. Le retour en boutique personnelle a besoin de l'autre
	 * moitié — les participations disparaissent, mais c'est `ShopLib::unshare()` qui décide livraison
	 * par livraison ce qui reste servi, en gardant les passées intactes.
	 *
	 * Les positions ne sont pas renumérotées : le retour les retire toutes, et il ne reste rien à
	 * classer.
	 */
	public static function deleteKeepingCatalogs(Share $e): void {

		parent::delete($e);

	}

	/**
	 * Oublie ce qui a été mémoïsé d'une boutique.
	 *
	 * Les mémoïsations ci-dessus vivent le temps d'une requête, et une requête qui écrit les
	 * participations les lit encore après les avoir changées.
	 */
	public static function clearCache(Shop $eShop): void {

		unset(self::$cacheList[$eShop['id']], self::$cacheMatch[$eShop['id']]);

		ShopLib::clearFeatureCache($eShop);

	}

	/**
	 * Les structures qu'un utilisateur pourrait faire entrer sur cette boutique.
	 *
	 * Une invitation rattache une structure et non une personne : l'invité choisit laquelle, parmi
	 * celles qu'il administre. Sont écartées celles qui participent déjà, ce qui comprend celle à
	 * qui la boutique appartient : la bascule en collective l'y fait entrer comme les autres.
	 */
	public static function getJoinableByUser(Shop $eShop, \user\User $eUser): \Collection {

		$eShop->expects(['id', 'structure']);

		return \structure\Structure::model()
			->join(\structure\Member::model(), 'm1.id = m2.structure')
			->join(\structure\Role::model(), 'm2.role = m3.id')
			->join(Share::model(), 'm1.id = m4.structure AND m4.shop = '.Share::model()->format($eShop), 'LEFT')
			->select(\structure\Structure::getSelection())
			->where('m1.type', \structure\Structure::PRODUCER)
			->where('m1.status', \structure\Structure::ACTIVE)
			->where('m2.user', $eUser)
			->where('m2.status', \structure\Member::IN)
			->where('m2.structureStatus', \structure\Member::ACTIVE)
			->where('m3.admin', TRUE)
			->where('m4.id IS NULL')
			->sort(['m1.name' => SORT_ASC])
			->getCollection(index: 'id');

	}

	public static function reorder(\shop\Shop $eShop): void {

		$cShare = self::getByShop($eShop);

		$position = 1;

		foreach($cShare as $eShare) {

			Share::model()->update($eShare, [
				'position' => $position++
			]);

		}

	}

}
