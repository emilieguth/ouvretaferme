<?php
namespace media;

/**
 * Les médias d'éléments qui vivent dans la base de leur structure (vignettes d'espèces et de matériel,
 * modèles 3D du décor, photos de la galerie et des entretiens) : un élément ne s'y retrouve pas sans
 * elle, et le ménage parcourt les bases.
 */
abstract class StructureVignetteLib extends MediaLib {

	/**
	 * Les vignettes que cite la base de `$eStructure`, connectée par l'appelant.
	 */
	abstract protected function getHashesByStructure(\structure\Structure $eStructure): array;

	/**
	 * Une base qui ne se lit pas n'arrête pas les autres, qui réactivent leurs vignettes. Rien n'y
	 * distingue en revanche une vignette encore citée d'une orpheline : tout ce que la passe a mis en
	 * SEARCHING pour ce type repasse ACTIVE, et le ménage de ce type attend la nuit suivante.
	 */
	public function clean(): bool {

		$cStructure = \structure\Structure::model()
			->select(['id'])
			->getCollection();

		$results = \structure\StructureLib::runByStructures($cStructure, function(\structure\Structure $eStructure) {

			try {

				$hashes = $this->getHashesByStructure($eStructure);

				if($hashes !== []) {
					$this->activeMedias($hashes);
				}

				return TRUE;

			} catch(\Throwable $e) {

				trigger_error('Vignettes '.$this->type.' non lues pour la structure #'.$eStructure['id'].' : '.$e->getMessage(), E_USER_WARNING);

				return FALSE;

			}

		});

		if(in_array(FALSE, $results, TRUE)) {
			$this->activeSearching();
		}

		return TRUE;

	}

}
?>
