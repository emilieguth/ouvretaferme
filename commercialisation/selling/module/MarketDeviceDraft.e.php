<?php
namespace selling;

class MarketDeviceDraft extends MarketDeviceDraftElement {

	// Une vente en cours se lit par qui vend sur le marché, comme le poste de caisse qui la tient (MarketDevice::canRead())
	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canSelling();

	}

	public function isTransferred(): bool {

		$this->expects(['status']);

		return $this['status'] === MarketDeviceDraft::TRANSFERRED;

	}

	/**
	 * La vente retient la clôture de sa caisse et se transfère sur un autre appareil : son poste la tient ou va la
	 * recevoir, et aucun de ses règlements n'est une carte passée au TPE, qui se rapproche de la vente sur le poste
	 * qui l'a encaissée (MarketDeviceLib::buildContent()). Une ligne OPEN sans `draft` est une pierre tombale, qui
	 * ne retient rien. L'état du poste se juge à part : acceptPull(), MarketDeviceDraftLib::getHeldByMarket().
	 */
	public function isHeld(): bool {

		$this->expects(['status', 'draft', 'content']);

		return (
			(
				$this->isTransferred() or
				$this['draft'] !== NULL
			) and
			MarketDeviceLib::getCheckoutPositions($this['content']) === []
		);

	}

	public function canPull(): bool {

		$this->expects(['structure']);
		return $this['structure']->canWriteSelling();

	}

	/**
	 * Un autre appareil ne prend la vente qu'à un poste de caisse qui la partage encore et qui se tait
	 * (MarketDevice::isSilent()) : un poste qui répond la termine lui-même, et le transfert en ferait deux maitres.
	 */
	public function acceptPull(): bool {

		$this->expects([
			'marketDevice' => ['signaledAt']
		]);

		return (
			$this->acceptPullClosing() and
			$this['marketDevice']->isSilent()
		);

	}

	/**
	 * Depuis le panneau de clôture, la vente se prend aussi à un poste de caisse qui répond (décidé le 2026-12-03) :
	 * elle retient la clôture, et celui qui clôture ne tient pas toujours l'appareil qui la terminerait. Le poste qui
	 * la perd l'apprend à son partage suivant (MarketDeviceDraftLib::share(), `taken`).
	 */
	public function acceptPullClosing(): bool {

		$this->expects([
			'marketDevice' => ['status', 'closedAt', 'lostAt']
		]);

		return (
			$this->isHeld() and
			$this['marketDevice']->acceptSharing()
		);

	}

	/** `$closing` dit que la vente se lit depuis le panneau de clôture. */
	public function assertPull(bool $closing = FALSE): bool {

		return (
			$this->canPull() and
			($closing ? $this->acceptPullClosing() : $this->acceptPull())
		);

	}

	public static function properties(\PropertyList $l): void {

		// Une heure de l'appareil, qui nomme la vente dans la liste : elle n'est bornée par rien d'autre que sa forme
		$l->property('startedAt')
			->replaceCheck(fn(string $startedAt): bool => Sale::isDeviceTime($startedAt));

		// Le client vient d'un id posté, qui se forge : il se relit dans la structure du marché, actif et particulier,
		// comme le client que l'appareil choisit en ligne (route marketDevice:grid). Un client que la caisse ne vend
		// plus est retiré plutôt que refusé, comme à la réception d'une vente (Sale::properties()) : l'appareil le garde
		// jusqu'à l'encaissement, qui le retirera aussi, et le partage du poste ne se bloque pas pour lui. Par référence,
		// le `set` pose la valeur de l'étape après elle.
		$l->property('customer')
			->addAfterCheck('sellable', function(Customer &$eCustomer): bool {

				$this->expects(['market' => ['structure']]);

				if(
					$eCustomer->notEmpty() and
					CustomerLib::getForMarketDevice($this['market'], $eCustomer)->empty()
				) {
					$eCustomer = new Customer();
				}

				return TRUE;

			});

		// Le contenu se juge comme celui d'une vente scellée, en entiers comme l'appareil le garde
		$l->property('content')
			->replaceCast(function(mixed &$value): bool {

				$value = is_array($value) ? MarketDeviceLib::buildDraftContent($value) : [];

				return $value !== [];

			});

	}

}
?>
