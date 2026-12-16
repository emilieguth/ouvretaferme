<?php
namespace selling;

/**
 * La clé d'envoi d'une vente en paiement différé (`notPaidKey`), tirée par l'appareil pour un envoi seul : le même
 * envoi renvoyé sous la même clé retrouve la vente du premier au lieu d'en créer une seconde
 * (MarketLib::createNotPaidFromMarketDevice()). Une ligne se pose dans la transaction qui crée la vente et ne
 * survit pas à son refus.
 */
class MarketDeviceNotPaidLib extends MarketDeviceNotPaidCrud {

	/**
	 * L'empreinte nomme le marché, que le contenu ne porte pas, et se calcule sur le contenu que construit
	 * MarketDeviceLib::buildNotPaidContent(), aux clés posées dans un ordre fixe : jamais sur un json relu.
	 */
	public static function getSha256(Sale $eSaleMarket, array $content): string {

		return hash('sha256', json_encode(['market' => $eSaleMarket['id']] + $content));

	}

	public static function getByKey(string $key): MarketDeviceNotPaid {

		return MarketDeviceNotPaid::model()
			->select(MarketDeviceNotPaid::getSelection())
			->whereKey($key)
			->get();

	}

	/**
	 * Sous le verrou de la configuration de la structure, que le premier envoi tient jusqu'à sa validation : ce verrou
	 * a déjà figé l'instantané de la transaction, et seule une lecture verrouillante lit la ligne validée depuis.
	 */
	public static function getByKeyForUpdate(string $key): MarketDeviceNotPaid {

		return MarketDeviceNotPaid::model()
			->select(MarketDeviceNotPaid::getSelection())
			->whereKey($key)
			->getForUpdate();

	}

	/**
	 * Le seul lieu où une clé déjà posée se reconnait comme le même envoi : même structure, même personne et même
	 * empreinte. Toute autre ligne sous cette clé est un conflit.
	 */
	public static function isReplay(MarketDeviceNotPaid $eMarketDeviceNotPaidSent, \structure\Structure $eStructure, \user\User $eUser, string $sha256): bool {

		$eMarketDeviceNotPaidSent->expects(['structure', 'user', 'sha256']);

		return (
			$eMarketDeviceNotPaidSent['structure']->is($eStructure) and
			$eMarketDeviceNotPaidSent['user']->is($eUser) and
			$eMarketDeviceNotPaidSent['sha256'] === $sha256
		);

	}

	/** Une clé déjà posée lève \DuplicateException, que l'appelant juge. */
	public static function create(MarketDeviceNotPaid $e): void {

		$e->expects(['structure', 'key', 'sha256', 'sale', 'user']);

		parent::create($e);

	}

}
?>
