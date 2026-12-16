<?php
namespace reference;

class WebsiteDomainUi {

	private static function isQrCodeAddress(WebsiteDomain $eWebsiteDomain, string $property): bool {

		if($eWebsiteDomain->exists() === FALSE) {
			return FALSE;
		}

		$internal = (\website\WebsiteUi::url($eWebsiteDomain) === \website\WebsiteUi::url($eWebsiteDomain, internalDomain: TRUE));

		return match($property) {
			'internalDomain' => $internal,
			'domain' => ($internal === FALSE)
		};

	}

	private static function getAddressWarning(): string {
		return \main\DesignUi::getCallout('warning', s("Avec cette nouvelle adresse, les QR codes déjà diffusés ne mèneront plus à votre site."), 'website-write-address-warning mt-1 mb-0 hide');
	}

	public static function p(string $property): \PropertyDescriber {

		$d = WebsiteDomain::model()->describer($property, [
			'internalDomain' => s("Adresse du site sur <u>{siteName}</u>"),
			'domain' => s("Nom de domaine"),
		]);

		switch($property) {

			case 'internalDomain' :
				$d->prepend = \Lime::getProtocol().'://'.\website\WebsiteSetting::domain().'/';
				$d->attributes = fn(\util\FormUi $form, WebsiteDomain $e) => self::isQrCodeAddress($e, 'internalDomain') ? ['oninput' => 'WebsiteManage.changeAddress(this)'] : [];
				$d->after = fn(\util\FormUi $form, WebsiteDomain $e) => \util\FormUi::info(s("Uniquement des chiffres, des lettres ou des tirets")).(self::isQrCodeAddress($e, 'internalDomain') ? self::getAddressWarning() : '');
				break;

			case 'domain' :
				$d->prepend = \Lime::getProtocol().'://';
				$d->placeholder = 'www.mondomaine.fr';
				$d->labelAfter = \util\FormUi::info(s("Votre domaine doit impérativement commencer par un sous-domaine (exemple : www)"));
				$d->attributes = fn(\util\FormUi $form, WebsiteDomain $e) => self::isQrCodeAddress($e, 'domain') ? ['oninput' => 'WebsiteManage.changeAddress(this)'] : [];

				$after = s("Si vous renseignez un nom de domaine, celui-ci est prioritaire par rapport à l'adresse du site sur <u>{siteName}</u>. Vous devez acheter et configurer séparément votre nom de domaine pour utiliser cette fonctionnalité, par exemple chez :");
				$after .= '<ul>';
					$after .= '<li><a href="https://www.ovhcloud.com/" target="_blank">OVH</a></li>';
					$after .= '<li><a href="https://www.gandi.net/" target="_blank">Gandi</a> (plus simple, mais plus cher)</li>';
				$after .= '</ul>';

				$d->after = fn(\util\FormUi $form, WebsiteDomain $e) => \util\FormUi::info($after).(self::isQrCodeAddress($e, 'domain') ? self::getAddressWarning() : '');

				break;

		}

		return $d;

	}

}
?>
