<?php
namespace sequence;

class Sequence extends SequenceElement {

	public static function getSelection(?\structure\Structure $eStructure = NULL): array {

		return parent::getSelection() + [
			'structure' => ['name'],
			'cCrop' => Crop::model()
				->select(Crop::getSelection())
				->delegateCollection('sequence', 'id', fn($c) => $c->sort(CropLib::sortByPlant())),
		];

	}

	public function active(): bool {
		return ($this['status'] === Sequence::ACTIVE);
	}

	public function canRead(): bool {

		$this->expects(['structure']);

		return $this['structure']->canWrite();

	}

	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	public static function properties(\PropertyList $l): void {

		$l->property('bedWidth')
			->addAfterCast('required', function(?int &$bedWidth): bool {

				try {
					$this->expects(['use']);
				} catch(\Exception) {
					return FALSE;
				}

				$this->expects(['use']);

				if($this['use'] === Sequence::BLOCK) {
					$bedWidth = NULL;
				}

				if($this['use'] === Sequence::BED and $bedWidth === NULL) {
					return FALSE;
				}

				return TRUE;

			});

		$l->property('alleyWidth')
			->addAfterCast('use', function(?int &$alleyWidth): bool {

				try {
					$this->expects(['use']);
				} catch(\Exception) {
					return FALSE;
				}

				$this->expects(['use']);

				if($this['use'] === Sequence::BLOCK) {
					$alleyWidth = NULL;
				}

				return TRUE;

			});

		$l->property('plantsList')
			->replaceCheck(function($plants): bool {

				$plants = (array)($plants ?? []);

				$cPlant = \plant\Plant::model()
					->select('id', 'structure')
					->whereId('IN', $plants)
					->getCollection();

				if($cPlant->empty()) {
					return FALSE;
				} else {

					foreach($cPlant as $ePlant) {
						if($ePlant->canRead() === FALSE) {
							return FALSE;
						}
					}

					$this['cPlant'] = $cPlant;
					return TRUE;
				}

			});

		// Les productions de Créer l'itinéraire, postées en blocs indexés comme Ajouter une série (`plant[n]`, `seedling[n]`…).
		// Ce n'est pas une colonne : SequenceLib::create() les écrit avec l'itinéraire, qu'elles ne précèdent pas en base
		$l->property('crops')
			->replaceSet(function(mixed $crops, \PropertyList $l): bool {

				if($l->isInvalid('cycle')) { // Les semaines se lisent selon le cycle, qui génère déjà une erreur
					return TRUE;
				}

				$this->expects(['structure', 'cycle']);

				$this['cCrop'] = new \Collection();
				// Un refus rend un tableau vide, et le FailWatch arrête la création
				$this['cCropCreate'] = SequenceLib::prepareCrops($this, $l->input)[1] ?? new \Collection();

				return TRUE;

			});

		$l->property('perennialLifetime')
			->addAfterCast('cycle', function(?int &$lifetime, \PropertyList $l): bool {

				if($l->isInvalid('cycle')) { // Le cycle génère déjà une erreur
					return TRUE;
				}

				$this->expects(['id', 'cycle']);

				if($this['cycle'] === Sequence::ANNUAL) {
					$lifetime = NULL;
				}

				return TRUE;

			});

	}

}
?>