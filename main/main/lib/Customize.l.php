<?php
namespace main;

/**
 * La carte « Personnalisez l'apparence » d'un site ou d'une boutique ne paraît que lorsqu'elle sert (décidé le
 * 2026-11-18) : dans les 30 jours qui suivent la création, quand l'offre qui ouvre la personnalisation finit dans
 * moins d'un mois, et quand elle a fini. Ce qu'elle dit de la fin ne vaut que pour une apparence enregistrée qui
 * n'est pas celle de base : une apparence de base ne change pas à la fin de l'offre, la carte garde alors son
 * invitation.
 */
class CustomizeLib {

	const NEW = 'new';
	const ENDING = 'ending';
	const ENDED = 'ended';

	const NEW_DAYS = 30;
	const ENDING_MONTHS = 1;

	/**
	 * `$featureEnd` est la fin que rend \structure\StructureLib::getFeatureEnd(). NULL quand la carte ne paraît pas ;
	 * `date` porte, avant la fin, le jour où l'apparence de base revient.
	 *
	 * @return array{state: string, date?: string}|null
	 */
	public static function getCard(string $createdAt, array $featureEnd, bool $customized): ?array {

		$date = \Clock::date();

		$ending = (
			$featureEnd !== [] and
			$featureEnd['ended'] === FALSE and
			$featureEnd['endDate'] < new \DateTimeImmutable($date)->modify('+'.self::ENDING_MONTHS.' month')->format('Y-m-d')
		);

		$ended = ($featureEnd !== [] and $featureEnd['ended']);

		if($customized and $ended) {
			return ['state' => self::ENDED];
		}

		if($customized and $ending) {
			return [
				'state' => self::ENDING,
				'date' => new \DateTimeImmutable($featureEnd['endDate'])->modify('+1 day')->format('Y-m-d'),
			];
		}

		if(
			$ending or
			$ended or
			$createdAt >= date('Y-m-d H:i:s', \Clock::shift('-'.self::NEW_DAYS.' days'))
		) {
			return ['state' => self::NEW];
		}

		return NULL;

	}

}
?>
