<?php
namespace selling;

class MarketDeviceSetAside extends MarketDeviceSetAsideElement {

	/** Les motifs d'une vente que le téléphone n'a pas pu sceller et qu'il déclare (MarketLib::declareFromMarket()). */
	const DECLARED = [MarketDeviceSetAside::SECRET_MISSING, MarketDeviceSetAside::SERVICE_UNANSWERED];

	// Une vente mise de côté a eu lieu hors des totaux du marché : la reprendre ou l'écarter est une décision de
	// gérant, et son contenu (articles, montants, règlements) ne se montre qu'à lui
	public function canRead(): bool {
		return $this->canReadBy(\user\ConnectionLib::getOnline());
	}

	public function canReadBy(\user\User $eUser): bool {

		$this->expects(['structure']);
		return $this['structure']->canManageBy($eUser);

	}

	public function isCorrection(): bool {

		$this->expects(['content']);

		return MarketDeviceLib::isCorrection($this['content']);

	}

	public function isReplacement(): bool {

		$this->expects(['content']);

		return MarketDeviceLib::isReplacement($this['content']);

	}

	/**
	 * Se reprend ce que le marché aurait reçu sans l'incident : un service rendu trop tôt, une vente reçue après la
	 * clôture, un numéro que l'appareil a réutilisé (décidé le 2026-10-16, Q3), une vente refusée parce
	 * que le marché ne vendait pas encore, que son vendeur a mise de côté (chantier caisse, L4, Q2 A tranchée le
	 * 2026-10-21). La reprise rejoue tout ce que l'envoi aurait jugé (MarketLib::resumeFromMarket()). Un sceau faux, un écart
	 * de calcul, un article inconnu ou un moyen supprimé rejoueraient le même refus, ou une vente dont rien ne
	 * prouve l'origine : ils restent hors du marché. Une carte que le TPE n'a pas encaissée aussi (CARD_UNPAID, décidé
	 * le 2026-10-17) : la vente n'a pas été payée. Un avoir refusé par son origine (CORRECTION_REFUSED) non
	 * plus : il rejouerait le même refus, comme la vente recréée dont l'avoir n'est pas entré, rangée sous le
	 * même motif. Une carte dont SumUp ne disait rien (CARD_UNREADABLE, décidé le 2026-11-10)
	 * se reprend : la reprise la relit, et la vente n'entre qu'une fois SumUp la disant passée. Une vente que le
	 * téléphone n'a pas pu sceller et qu'il a déclarée (DECLARED, décidé le 2026-11-25) aussi : elle a été encaissée,
	 * seul le poste manquait. Sauf si elle ne s'écrirait pas : sans règlement, dont une vente de caisse ne se passe
	 * jamais, avec des règlements qui ne font pas le total que le vendeur a vu, ou réglée par une cagnotte qui n'a pas été
	 * débitée. Le gérant la laisse alors hors du marché. Une vente renvoyée sous un
	 * poste après que sa déclaration a été ajoutée ou laissée hors du marché (UNSEALED_DONE) ne se reprend pas : elle
	 * compterait deux fois. La vente reprise entre dans les totaux, donc sur un marché qui vend.
	 */
	public function acceptResume(): bool {

		$this->expects(['reason', 'market' => ['profile', 'preparationStatus']]);

		return (
			$this->isWaiting() and
			in_array($this['reason'], [MarketDeviceSetAside::SERVICE_RETURNED, MarketDeviceSetAside::AFTER_CLOSE, MarketDeviceSetAside::SEQUENCE_REUSED, MarketDeviceSetAside::REFUSED, MarketDeviceSetAside::CARD_UNREADABLE, ...MarketDeviceSetAside::DECLARED]) and
			$this->isDeclaredWithoutPayment() === FALSE and
			$this->isDeclaredTotalMismatch() === FALSE and
			$this->isDeclaredWithWallet() === FALSE and
			$this['market']->isMarketSelling()
		);

	}

	/**
	 * Une vente mise de côté faute de carte encaissée (CARD_UNPAID), parce que sa carte ne se rapprochait pas
	 * (MISMATCH), ou parce que SumUp n'en disait rien (CARD_UNREADABLE, qui se reprend aussi sur sa propre carte),
	 * se reprend seulement en remplaçant la carte scellée par un envoi que le TPE du poste a encaissé à son montant
	 * (MarketLib::resumeFromMarketWithCheckouts(), décidé le 2026-11-07), par le gérant qui choisit l'envoi parmi les
	 * cartes libres du poste (lot carte-libre). Comme toute reprise, sur un marché qui vend.
	 */
	public function acceptResumeWithCheckouts(): bool {

		$this->expects(['reason', 'market' => ['profile', 'preparationStatus']]);

		return (
			$this->isWaiting() and
			in_array($this['reason'], [MarketDeviceSetAside::CARD_UNPAID, MarketDeviceSetAside::MISMATCH, MarketDeviceSetAside::CARD_UNREADABLE]) and
			$this['market']->isMarketSelling()
		);

	}

	/**
	 * Une vente que la règle des signes d'avant le 2026-11-19 mettait de côté sous MISMATCH parce qu'elle portait une
	 * ligne à prix unitaire négatif, une consigne reprise, et que la règle d'aujourd'hui accepte
	 * (MarketLib::acceptMarketDeviceSigns()) : hors d'un avoir, aucune quantité négative, et des règlements tous du
	 * signe du total, négatif pour une consigne reprise seule, que l'appareil règle en rendant l'argent. Aucun ne
	 * recrédite une cagnotte, ce que seul un avoir fait (MarketLib::acceptMarketDeviceWallet()). Le motif garde le
	 * sceau : MISMATCH n'est posé qu'après sa vérification, que la reprise ne refait pas. Une vente réglée par une
	 * carte du TPE est laissée au gérant, sa reprise interrogeant SumUp.
	 *
	 * Le script correctif qui reprenait ces ventes est retiré. Cette méthode et acceptResumeNegativeUnitPrice() restent
	 * pour le bloc `## Vérifier` de migration/2026-11-18-caisse-prix-negatif-reprise.md et de
	 * migration/2026-11-19-caisse-consigne-seule-reprise.md, qui doit répondre tant que le fichier existe
	 * (migration/README.md).
	 */
	public function isNegativeUnitPriceMismatch(): bool {

		$this->expects(['structure', 'status', 'reason', 'content']);

		if(
			$this->isWaiting() === FALSE or
			$this['reason'] !== MarketDeviceSetAside::MISMATCH or
			MarketDeviceSetAsideLib::isHeaderOnly($this['content']) or
			MarketDeviceLib::isCorrection($this['content']) or
			MarketDeviceLib::getCheckoutPositions($this['content']) !== [] or
			MarketLib::acceptMarketDeviceSigns($this['content']) === FALSE
		) {
			return FALSE;
		}

		if(array_sum(array_column($this['content']['payments'], 'amount')) < 0) {

			$eMethodWallet = \payment\MethodLib::getByFqn($this['structure'], \payment\MethodLib::WALLET);

			if(
				$eMethodWallet->notEmpty() and
				in_array($eMethodWallet['id'], array_column($this['content']['payments'], 'method'), TRUE)
			) {
				return FALSE;
			}

		}

		return (array_filter(array_column($this['content']['items'], 'unitPrice'), fn(int $value): bool => $value < 0) !== []);

	}

	/**
	 * La vente de isNegativeUnitPriceMismatch() se reprenait par un script correctif, jamais depuis l'écran : MISMATCH ne
	 * dit pas lequel des contrôles l'a refusée. Comme toute reprise, sur un marché qui vend.
	 */
	public function acceptResumeNegativeUnitPrice(): bool {

		$this->expects(['market' => ['profile', 'preparationStatus']]);

		return (
			$this->isNegativeUnitPriceMismatch() and
			$this['market']->isMarketSelling()
		);

	}

	public function acceptDismiss(): bool {

		return $this->isWaiting();

	}

	public function assertResume(): bool {

		return (
			$this->canWrite() and
			$this->acceptResume()
		);

	}

	public function assertResumeWithCheckouts(): bool {

		return (
			$this->canWrite() and
			$this->acceptResumeWithCheckouts()
		);

	}

	public function assertDismiss(): bool {

		return (
			$this->canWrite() and
			$this->acceptDismiss()
		);

	}

	public function isDeclared(): bool {

		$this->expects(['reason']);

		return in_array($this['reason'], MarketDeviceSetAside::DECLARED, TRUE);

	}

	public function isDeclaredWithoutPayment(): bool {

		if($this->isDeclared() === FALSE) {
			return FALSE;
		}

		$this->expects(['content']);

		return ($this['content']['payments'] === []);

	}

	/**
	 * Le gérant décide sur le total que le vendeur a vu, et la vente écrite vaut ce que soldent ses règlements
	 * (MarketLib::acceptMarketDeviceSale()) : une vente déclarée dont les deux diffèrent ne s'écrirait pas pour ce montant.
	 */
	public function isDeclaredTotalMismatch(): bool {

		if($this->isDeclared() === FALSE) {
			return FALSE;
		}

		$this->expects(['content']);

		return ($this['content']['total'] !== MarketLib::getMarketDeviceTotal($this['content']));

	}

	/** La cagnotte d'une vente déclarée n'a pas été débitée, comme celle de toute vente de l'API. */
	public function isDeclaredWithWallet(): bool {

		if($this->isDeclared() === FALSE) {
			return FALSE;
		}

		$this->expects(['structure', 'content']);

		return MarketLib::hasMarketDeviceWallet($this['content'], \payment\MethodLib::getForMarketDevice($this['structure']));

	}

	public function isWaiting(): bool {

		$this->expects(['status']);

		return ($this['status'] === MarketDeviceSetAside::WAITING);

	}

	/** Seule la déclaration d'une vente que le téléphone n'a pas pu sceller passe par build(). */
	public static function properties(\PropertyList $l): void {

		// Tirée par le téléphone pour cette vente seule, en hexadécimal minuscule comme les autres empreintes de la caisse
		$l->property('key')
			->required()
			->addBeforeCast('string', fn(mixed $key): bool => ($key === NULL or is_string($key)))
			->addAfterCheck('hex', fn(string $key): bool => preg_match('/^[0-9a-f]{32}\z/', $key) === 1);

		$l->property('reason')
			->required()
			->addAfterCheck('declared', fn(string $reason): bool => in_array($reason, MarketDeviceSetAside::DECLARED, TRUE));

	}

}
?>
