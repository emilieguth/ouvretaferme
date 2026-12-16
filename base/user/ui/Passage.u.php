<?php
namespace user;

/**
 * Les liens de l'hôte vers www (`PassageLib`) et l'écran qui demande de continuer avec le compte de
 * l'hôte quand le passage ne peut pas se faire sans le dire.
 */
class PassageUi {

	public function __construct() {
		\Asset::css('user', 'user.css');
	}

	/**
	 * L'adresse d'une page de www : sous un hôte déclaré, elle passe par l'émission, qui emporte le
	 * compte connecté. Le lien qui la porte prend `getNavigation()`.
	 */
	public static function url(string $path): string {

		if(\Lime::isSessionHost(\Lime::getServerName())) {
			return '/user/passage?target='.urlencode($path);
		} else {
			return \Lime::getUrl().$path;
		}

	}

	/**
	 * L'adresse d'une page de www dans un écran que www et un hôte déclaré rendent tous deux : sous www, le chemin
	 * reste relatif, comme tout lien du produit, et l'écran y est le même que sans hôte.
	 */
	public static function urlRelative(string $path): string {

		if(\Lime::isSessionHost(\Lime::getServerName())) {
			return self::url($path);
		} else {
			return $path;
		}

	}

	/**
	 * Ce que porte un lien de `url()` à côté de son adresse. Sous un hôte déclaré, l'émission répond par
	 * une redirection vers une autre origine, qu'une navigation ajax ne peut pas suivre ; sous www, le
	 * lien reste sur son origine et garde la navigation ajax.
	 */
	public static function getNavigation(): string {
		return \Lime::isSessionHost(\Lime::getServerName()) ? ' data-ajax-navigation="never"' : '';
	}

	/**
	 * `getNavigation()` pour un lien dont l'adresse vient d'ailleurs et peut être un passage ou non.
	 */
	public static function getNavigationOf(string $url): string {
		return str_starts_with($url, '/user/passage?') ? self::getNavigation() : '';
	}

	public static function urlEnter(string $token): string {
		return \Lime::getUrl().'/user/passage:enter?token='.$token;
	}

	public static function urlConfirm(string $host, string $token, string $nonce): string {
		return \Lime::getHostUrl($host).'/user/passage:confirm?token='.$token.'&nonce='.$nonce;
	}

	/**
	 * Le compte se nomme sans son adresse : l'écran s'affiche aussi à qui a reçu le lien d'un autre.
	 */
	public function enter(User $eUser, string $host, string $url): string {

		$h = '<div class="login-form">';

			$h .= '<p>'.s("Le compte de <b>{name}</b> est ouvert sur {host}. Voulez-vous l'utiliser sur {siteName} ?", [
				'host' => encode($host),
				'name' => $eUser->getName()
			]).'</p>';

			$h .= '<div class="login-submit">';
				$h .= '<a href="'.encode($url).'" class="btn btn-primary" data-ajax-navigation="never">'.s("Utiliser ce compte").'</a>';
				$h .= '<div class="login-forgotten-password">';
					$h .= '<a href="/">'.s("Aller à l'accueil sans ce compte").'</a>';
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

}
?>
