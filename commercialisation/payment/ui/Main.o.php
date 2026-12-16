<?php
namespace payment;

class MainObserverUi {

	public static function getAdminLinks(): array {

		return [
			'payment' => ['/payment/admin/', \Asset::icon('wallet').'<div class="base-nav-link-legend">'.s("Paiement").'</div>'],
		];

	}

}
?>
