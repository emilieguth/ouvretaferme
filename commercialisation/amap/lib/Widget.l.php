<?php
namespace amap;

/**
 * Les widgets qu'une AMAP pose sur son site internet : ses producteurs, le calendrier de ses distributions et
 * le bouton d'adhésion.
 */
class WidgetLib {

	const PREVIEW = 4;

	/**
	 * La règle de publication se lit ici, comme celle du widget de boutique, et jamais par `canRead()` :
	 * `amap\Producer::canRead()` répond non à un visiteur anonyme, et l'ouvrir donnerait la liste à
	 * tous les écrans qui l'appellent.
	 */
	public static function getProducers(\website\Website $eWebsite, int $limit = 0): \Closure {

		$eStructure = $eWebsite['structure'];

		if($eStructure->isAmap() === FALSE) {
			return fn() => '';
		}

		$cProducer = ProducerLib::getByAmap($eStructure, Producer::ACTIVE, [
			'description', 'photo',
			'producer' => ['name', 'logo', 'legalCity', 'url', 'organic']
		]);

		$total = $cProducer->count();

		if($limit > 0 and $total > $limit) {
			$cProducer = $cProducer->slice(0, $limit);
		}

		return fn() => new WidgetUi()->getProducers($cProducer, $total);

	}

	/**
	 * Le calendrier des distributions à venir, annulées comprises : une date retirée du calendrier
	 * public ne dit pas à l'amapien ce qu'un badge « Annulée » lui dit.
	 */
	public static function getDistributions(\website\Website $eWebsite, int $limit = 0): \Closure {

		$eStructure = $eWebsite['structure'];

		if($eStructure->isAmap() === FALSE) {
			return fn() => '';
		}

		$cDistribution = DistributionLib::getUpcomingByAmap($eStructure, [
			'id', 'status', 'slotStart', 'slotEnd',
			'shopDate' => ['deliveryDate', 'points']
		], onlyActive: FALSE);

		// Le créneau de chaque ligne retombe sur ceux des points quand la distribution n'en porte pas
		// (`DistributionUi::getSlotValue()`).
		DistributionLib::fillPoints($cDistribution);

		$eDistributionNext = $cDistribution->find(fn(Distribution $eDistribution) => $eDistribution['status'] !== Distribution::CANCELED, limit: 1, default: new Distribution());

		DistributionLib::fillWithYear(new \Collection([$eDistributionNext]));

		$total = $cDistribution->count();

		if($limit > 0 and $total > $limit) {
			$cDistribution = $cDistribution->slice(0, $limit);
		}

		return fn() => new WidgetUi()->getDistributions($cDistribution, $eDistributionNext, $total);

	}

	public static function hasMembership(\website\Website $eWebsite): bool {

		$eStructure = $eWebsite['structure'];

		return (
			$eStructure->isAmap() and
			$eStructure->conf(Configuration::class)->hasFeature('form')
		);

	}

	public static function getMembership(\website\Website $eWebsite): \Closure {

		if(self::hasMembership($eWebsite) === FALSE) {
			return fn() => '';
		}

		$eStructure = $eWebsite['structure'];
		$eConfiguration = $eStructure->conf(Configuration::class);

		// L'échéance d'une adhésion prise aujourd'hui, celle que le bureau proposera s'il l'accepte.
		$endAt = $eConfiguration->hasFeature('membership') ? MembershipLib::getDefaultEndAt($eConfiguration, \Clock::date()) : NULL;

		// Des permanences allumées sans aucun poste ne font tenir de permanence à personne.
		$hasDuties = ($eConfiguration->hasFeature('duties') and $eConfiguration['duties'] !== []);

		return fn() => new WidgetUi()->getMembership($eStructure, $eConfiguration, $endAt, $hasDuties);

	}

}
?>
