<?php
namespace selling;

/**
 * Les ventes en cours que les postes de caisse partagent (lot R17) et se transfèrent (lot R18) : leur ligne dans la
 * liste des ventes, leur lecture depuis un autre écran que celui du poste qui les tient, le menu qui les transfère et
 * les textes de la caisse qui en parlent.
 */
class MarketDeviceDraftUi {

	/** `$origin` dit d'où la vente s'ouvre : `close` pour le panneau de clôture, où elle se transfère aussi d'un poste qui répond. */
	public static function url(Sale $eSaleMarket, MarketDeviceDraft $e, ?string $origin = NULL): string {
		return SaleUi::urlMarketPage($eSaleMarket, 'encours/'.$e['id']).'?menu'.($origin === NULL ? '' : '&origin='.urlencode($origin));
	}

	/**
	 * La ligne d'une vente en cours partagée, sous la vignette du vendeur de son poste. Le poste qui la tient la cache
	 * (`data-market-device-shared`) : il dessine la sienne. Un poste qui se tait le dit à côté du montant (planche R17,
	 * F1). `data-revision` et `data-stale` sont ce que la caisse compare à ce que les postes partagent
	 * (MarketDeviceDraftLib::getSignature()). Depuis l'écran de la caisse, elle s'ouvre à côté de lui, qui en lit la page
	 * seule (`data-market-device-received`).
	 */
	public function getListItem(Sale $eSaleMarket, MarketDeviceDraft $e, bool $selected): string {

		$time = \util\DateUi::numeric($e['startedAt'], \util\DateUi::TIME);

		$h = '<a href="'.self::url($eSaleMarket, $e).'" class="market-sales-item market-sales-item-draft'.($selected ? ' selected' : '').'" data-market-device-at="'.$e['startedAt'].'" data-market-device-shared="'.$e['marketDevice']['id'].'" data-id="'.$e['id'].'" data-revision="'.$e['revision'].'" data-stale="'.($e['stale'] ? 1 : 0).'" '.attr('data-market-device-received', '/selling/market:shared?id='.$eSaleMarket['id'].'&subId='.$e['id']).'>';

			$h .= '<div class="market-sales-owner">';
				$h .= \user\UserUi::getVignette($e['marketDevice']['user'], '2.5rem');
			$h .= '</div>';
			$h .= '<div>';
				$h .= '<div class="market-sales-customer">';
					if($e['customer']->empty()) {
						$h .= s("Vente de {time}", ['time' => $time]);
					} else {
						$h .= s("{user} à {time}", ['user' => encode($e['customer']->getName()), 'time' => $time]);
					}
				$h .= '</div>';
				$h .= '<div class="market-sales-sign">';
					$h .= '<small>'.\util\TextUi::money($e['total']).'</small>';
					if($e['stale']) {
						$h .= '<span>'.\Asset::icon('wifi-off').' <small>'.s("depuis {time}", ['time' => $this->getSignaledTime($e['marketDevice'])]).'</small></span>';
					}
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</a>';

		return $h;

	}

	/**
	 * La vente en cours d'un autre poste de caisse, lue sans la toucher (planche R17, V2) : sa tête, d'où elle vient, puis
	 * la carte de caisse, son total, sa remise et ses règlements déjà saisis à la place qu'ils ont sur le poste qui la
	 * tient, enfin ses articles comme la page d'une vente les montre. Elle n'a ni menu ni geste, seul ce poste la change,
	 * sauf quand il se tait, ou qu'elle est ouverte depuis le panneau de clôture (`$e['closing']`) : un autre appareil
	 * la prend alors sur son poste (MarketDeviceDraftLib::pull()), et le bouton dit d'où il vient (`data-closing`).
	 */
	public function getRead(MarketDeviceDraft $e, Sale $eSaleMarket, Sale $eSale, \Collection $cItem, \Collection $cMethod): string {

		$content = $e['content'];
		$closing = $e['closing'] ?? FALSE;

		$h = '<div id="market-device-shared">';

			$h .= '<div class="market-customer">';

				$h .= \main\DesignUi::getTitle(
					NULL,
					'<div>'.
						'<h2 class="market-sale-title" style="margin-bottom: 0.25rem">'.\Asset::icon('circle-fill', ['class' => 'color-todo']).'  '.s("Vente de {date}", ['date' => \util\DateUi::numeric($e['startedAt'], \util\DateUi::TIME)]).'</h2>'.
						'<div class="util-annotation">'.$this->getWhere($e).'</div>'.
					'</div>',
					// Le serveur ne sait pas quel appareil lit la vente : celui qui tient un autre poste ouvert montre le geste
					$e->assertPull($closing) ?
						'<div>'.
							'<a class="btn btn-primary hide" data-market-device-pull="'.$e['id'].'" data-revision="'.$e['revision'].'" data-device="'.$e['marketDevice']['id'].'"'.($closing ? ' data-closing="1"' : '').' onrender="SellingMarketDeviceShare.showPull(this)">'.s("Transférer sur cet appareil").'</a>'.
							// L'appareil sans poste de caisse lit le même geste, qui commence par lui en ouvrir un
							'<a href="'.MarketDeviceUi::urlLoad($eSaleMarket).'" class="btn btn-primary hide" '.MarketDeviceUi::getShown('load').'>'.s("Transférer sur cet appareil").'</a>'.
						'</div>' :
						''
				);

				$h .= '<div class="util-block market-checkout">';
					$h .= '<div class="market-checkout-head">';
						$h .= '<div class="market-checkout-total">';
							$h .= '<div class="util-figure-value"><span>'.\util\TextUi::money($e['total']).'</span> <small>'.s("{articles} · {customer}", ['articles' => p("{value} article", "{value} articles", $cItem->count()), 'customer' => $e['customer']->empty() ? s("Client anonyme") : encode($e['customer']->getName())]).'</small></div>';
							if($content['discountPercent'] > 0) {
								$h .= '<small class="color-muted">'.s("Remise de {value} %", $content['discountPercent']).'</small>';
							}
							if($content['discountValue'] > 0) {
								$h .= '<small class="color-muted">'.s("Remise de {value}", \util\TextUi::money($content['discountValue'] / 100)).'</small>';
							}
						$h .= '</div>';
						if($content['payments'] !== []) {
							$h .= '<div class="market-checkout-payments">';
								foreach($content['payments'] as $payment) {
									$method = $cMethod->offsetExists($payment['method']) ? encode($cMethod[$payment['method']]['name']) : s("Moyen de règlement supprimé");
									$h .= '<div class="market-checkout-payment"><span>'.$method.'</span><b>'.\util\TextUi::money($payment['amount'] / 100).'</b></div>';
								}
							$h .= '</div>';
						}
					$h .= '</div>';
				$h .= '</div>';

			$h .= '</div>';

			if($cItem->notEmpty()) {
				$h .= new ItemUi()->getItemsTable($eSale, $cItem, hide: ['actions']);
			}

		$h .= '</div>';

		return $h;

	}

	/** D'où vient la vente : le poste de caisse qui la tient, et son dernier signe de vie ou son silence. */
	protected function getWhere(MarketDeviceDraft $e): string {

		$eMarketDevice = $e['marketDevice'];
		$ofSeller = MarketDeviceUi::getOfSellers(new \Collection([$eMarketDevice['user']]));

		if($e['stale']) {
			return s("Sur le poste de caisse {ofSeller}, sans réseau depuis {time}", ['ofSeller' => $ofSeller, 'time' => $this->getSignaledTime($eMarketDevice)]);
		}

		return s("Sur le poste de caisse {ofSeller}, à jour à {time}", ['ofSeller' => $ofSeller, 'time' => $this->getSignaledTime($eMarketDevice)]);

	}

	/** L'heure du dernier signe de vie d'un poste de caisse, ou de son ouverture s'il n'a encore rien partagé. */
	protected function getSignaledTime(MarketDevice $eMarketDevice): string {
		return \util\DateUi::numeric($eMarketDevice['signaledAt'] ?? $eMarketDevice['createdAt'], \util\DateUi::TIME_HOUR_MINUTE);
	}

	/**
	 * Le transfert dans le menu d'une vente en cours de l'appareil (planche R18, G2 et E1). Les postes de caisse
	 * auxquels transférer arrivent avec chaque partage (getTargets()) dans `data-market-device-transfer`, et la caisse
	 * montre la section ou la raison qui la grise, une seule à la fois. Un poste seul sur le marché n'a personne à qui
	 * transférer : le menu ne lui en parle pas.
	 */
	public function getTransferMenu(): string {

		$transfer = s("Transférer à un autre poste de caisse");

		$h = '<div class="hide" data-market-device-show="transfer">';
			$h .= '<div class="dropdown-subtitle">'.$transfer.'</div>';
			$h .= '<div data-market-device-transfer></div>';
		$h .= '</div>';
		$h .= $this->getTransferRefused($transfer, 'transfer-offline', s("Le transfert a besoin du réseau."));
		$h .= $this->getTransferRefused($transfer, 'transfer-charging', s("Un paiement est en cours sur le TPE."));
		$h .= $this->getTransferRefused($transfer, 'transfer-card', s("Un règlement par carte est déjà encaissé sur ce poste de caisse."));
		$h .= '<div class="dropdown-divider hide" data-market-device-show="transfer transfer-offline transfer-charging transfer-card"></div>';

		return $h;

	}

	protected function getTransferRefused(string $transfer, string $state, string $reason): string {
		return '<a class="dropdown-item disabled hide" data-market-device-show="'.$state.'"><div class="util-item-label">'.$transfer.'</div><div class="util-item-more">'.$reason.'</div></a>';
	}

	/**
	 * Les postes de caisse auxquels la vente se transfère, que la caisse pose dans le menu (getTransferMenu()). Un
	 * poste qui se tait se grise avec sa raison (planche R18, E1). Le geste demande confirmation, dont la caisse
	 * complète l'heure et le montant de la vente.
	 */
	public function getTargets(\Collection $cMarketDeviceTarget): string {

		$h = '';

		foreach($cMarketDeviceTarget as $eMarketDevice) {

			$label = '<div class="util-item-label">'.\user\UserUi::getVignette($eMarketDevice['user'], '1.5rem').' '.encode($eMarketDevice['user']->getName()).'</div>';

			if($eMarketDevice['stale']) {
				$h .= '<a class="dropdown-item disabled">'.$label.'<div class="util-item-more">'.s("Sans réseau depuis {time}", ['time' => $this->getSignaledTime($eMarketDevice)]).'</div></a>';
			} else {
				$ofSeller = MarketDeviceUi::getOfSellers(new \Collection([$eMarketDevice['user']]));
				$confirm = s("Transférer la vente de {time} ({amount}) au poste de caisse {ofSeller} ?", ['time' => '{time}', 'amount' => '{amount}', 'ofSeller' => $ofSeller]);
				$h .= '<a class="dropdown-item" data-market-device-action="transfer" data-target="'.$eMarketDevice['id'].'" '.attr('data-of-seller', $ofSeller).' '.attr('data-market-device-confirm', $confirm).'>'.$label.'<div class="util-item-more">'.s("Ouvert à {time}", ['time' => \util\DateUi::numeric($eMarketDevice['createdAt'], \util\DateUi::TIME_HOUR_MINUTE)]).'</div></a>';
			}

		}

		return $h;

	}

	/** Ce que le poste de caisse qui donne une vente lit une fois le transfert pris (planche R18, R1). */
	public function getTransferred(MarketDeviceDraft $e, MarketDevice $eMarketDeviceTarget): string {
		return s("Vente de {time} transférée à {user}", ['time' => \util\DateUi::numeric($e['startedAt'], \util\DateUi::TIME), 'user' => encode($eMarketDeviceTarget['user']->getName())]);
	}

	/** Ce que le poste de caisse qui reçoit une vente lit à son arrivée (planche R18, R1). */
	public function getReceived(MarketDeviceDraft $e): string {

		// Une vente revient au poste de caisse qui l'a donnée quand celui qui devait la prendre se ferme avant
		if($e['transferredFrom']->is($e['marketDevice'])) {
			return s("Vente de {time} revenue sur ce poste de caisse", [
				'time' => \util\DateUi::numeric($e['startedAt'], \util\DateUi::TIME)
			]);
		}

		return s("Vente de {time} reçue {ofSeller}", [
			'time' => \util\DateUi::numeric($e['startedAt'], \util\DateUi::TIME),
			'ofSeller' => MarketDeviceUi::getOfSellers(new \Collection([$e['transferredFrom']['user']]))
		]);

	}

	/**
	 * La vente qui attend le réseau pour partir à un autre poste de caisse, figée jusque-là (planche R18, E1), dans le
	 * gabarit de la vente de l'appareil. La caisse y pose le vendeur du poste qui la recevra.
	 */
	public function getTransferWait(): string {

		$h = '<div class="util-block-todo hide" data-market-device-show="transferring">';
			$h .= '<h4>'.s("Le transfert attend le réseau").'</h4>';
			$h .= '<p data-market-device-text="transferring" '.attr('data-market-device-label', s("La vente part au poste de caisse {ofSeller} dès que le réseau revient. Elle ne se modifie pas d'ici là.", ['ofSeller' => '{ofSeller}'])).'></p>';
		$h .= '</div>';

		return $h;

	}

}
?>
