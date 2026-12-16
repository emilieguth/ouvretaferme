<?php
namespace amap;

class DistributionContent extends DistributionContentElement {

	// L'état du contenu d'une date pour le producteur (`DistributionContentLib::fillByProducer()`) : une
	// formule sans contenu, tout écrit avant le jour d'annonce, tout écrit et ce jour venu.
	const TO_ANNOUNCE = 'to-announce';
	const WRITTEN = 'written';
	const ANNOUNCED = 'announced';

	/**
	 * Le contenu d'une formule se lit partout où se lit la formule : le producteur et le collectif de
	 * l'AMAP. Une seule règle, celle du contrat.
	 */
	public function canRead(): bool {

		$this->expects(['contractProduct']);
		return $this['contractProduct']->canRead();

	}

	/**
	 * ⚠️ Épinglé et non hérité : `canWrite()` retomberait sur `canRead()`, qui ouvre au bureau et au
	 * référent. Annoncer ce que contient le panier est le geste du producteur, avec le droit d'écrire
	 * ses ventes.
	 */
	public function canWrite(): bool {

		$this->expects(['contractProduct' => ['contract' => ['producer' => ['producer']]]]);
		return $this['contractProduct']['contract']['producer']['producer']->canWriteSelling();

	}

}
?>
