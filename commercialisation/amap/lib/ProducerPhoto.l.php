<?php
namespace amap;

/**
 * La photo qu'une AMAP pose sur un de ses producteurs (`Producer.photo`), montrée en tête de sa fiche
 * sur la page Producteurs du site de l'AMAP. Elle appartient à l'AMAP, comme la présentation : le même
 * producteur en a une par AMAP qu'il livre.
 */
class ProducerPhotoLib extends \media\MediaLib {

	protected $type = 'amap-producer-photo';

	/**
	 * La paire de la présentation, que la photo accompagne dans le même panneau : le bureau de l'AMAP
	 * (`canWrite()`), sur un producteur qu'elle n'a pas retiré (`acceptUpdate()`).
	 */
	public function buildElement(): Producer {

		$eProducer = POST('id', 'amap\Producer');

		if(
			$eProducer->empty() or
			Producer::model()
				->select(Producer::getSelection())
				->get($eProducer) === FALSE
		) {
			throw new \NotExistsAction('Producer');
		}

		if($eProducer->canWrite() === FALSE) {
			throw new \NotAllowedAction('canWrite');
		}

		if($eProducer->acceptUpdate() === FALSE) {
			throw new \NotExpectedAction('acceptUpdate');
		}

		return $eProducer;

	}

}
?>
