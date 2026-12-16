<?php
namespace main;

/**
 * Ce que la page des formations et l'accueil des producteurs affichent pareil d'une date : ses heures
 * et le lien d'inscription.
 */
class TrainingUi {

	/**
	 * L'inscription se prend chez l'organisme quand la date ou sa formation en donne l'adresse : la
	 * page publique du réseau n'y ajouterait qu'un clic de plus vers le même formulaire. Sinon,
	 * l'inscription se fait sur la page publique de la date.
	 */
	public static function getEnroll(\structure\Community $eCommunity, \learning\Date $eDate, string $class): string {
		return self::getEnrollLink($eCommunity, $eDate, $class, self::isWaiting($eDate) ? s("Liste d'attente") : s("S'inscrire"));
	}

	/**
	 * Le même lien, au nom de la formation, pour un rang de date qui dit déjà la date et l'heure.
	 */
	public static function getEnrollNamed(\structure\Community $eCommunity, \learning\Date $eDate): string {
		return self::getEnrollLink($eCommunity, $eDate, '', encode($eDate['course']['name']));
	}

	// La liste d'attente se tient sur la page publique de la date : un formulaire de l'organisme n'en dit rien.
	private static function isWaiting(\learning\Date $eDate): bool {
		return (
			$eDate->getExternalUrl() === NULL and
			$eDate->isWaitingForNew()
		);
	}

	private static function getEnrollLink(\structure\Community $eCommunity, \learning\Date $eDate, string $class, string $label): string {

		$url = $eDate->getExternalUrl();
		$attribute = ($class === '') ? '' : ' class="'.$class.'"';

		if($url !== NULL) {
			return '<a href="'.encode($url).'" target="_blank"'.$attribute.'>'.$label.'</a>';
		}

		return '<a href="'.\learning\DatePublicUi::urlDate($eCommunity, $eDate).'"'.$attribute.'>'.$label.'</a>';

	}

	public static function getDateSchedule(\learning\Date $eDate): string {
		return s("{day}, {hours}", [
			'day' => \learning\DateUi::getDayName(substr($eDate['startAt'], 0, 10)),
			'hours' => self::getHours(substr($eDate['startAt'], 11, 5), substr($eDate['endAt'], 11, 5)),
		]);
	}

	public static function getHours(string $start, string $end): string {
		return s("{start} à {end}", [
			'start' => str_replace([':00', ':'], 'h', $start),
			'end' => str_replace([':00', ':'], 'h', $end),
		]);
	}

}
?>
