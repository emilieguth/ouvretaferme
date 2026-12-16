<?php
namespace quotation;

/**
 * Les filières qu'une ferme accepte de renseigner.
 *
 * Une ligne par filière suivie, là où la réponse tenait dans un masque de six bits
 * (`structure\Configuration::quotationSectors`) : les filières d'un groupe n'ont pas
 * de bit et ne pouvaient donc pas y entrer.
 *
 * ⚠️ L'absence de réponse ne se lit pas ici — aucune ligne veut dire « ne suit
 * rien », qui est une réponse valable. C'est `Configuration::quotationSectorsAt` qui
 * distingue les deux, exactement comme avec le masque.
 */
class FollowLib extends FollowCrud {

	/**
	 * `structure` vient de la session. Il n'y a pas d'update : la table dit le suivi
	 * par la présence d'une ligne, on en crée une ou on la retire.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['sector'];
	}

	/**
	 * Ce que la ferme suit, indexé par filière.
	 */
	public static function getByStructure(\structure\Structure $eStructure): array {

		$cFollow = Follow::model()
			->select(['sector'])
			->whereStructure($eStructure)
			->getCollection();

		return array_flip($cFollow->getColumnCollection('sector')->getIds());

	}

	/**
	 * Aligne les filières suivies sur ce que la ferme vient de cocher.
	 *
	 * Les filières proposables sont relues ici et non prises de l'entrée : le POST est
	 * contournable, et une ferme ne suit que ce que Ouvretaferme ou l'un de ses groupes
	 * lui propose.
	 */
	public static function updateByStructure(\structure\Structure $eStructure, array $input): void {

		$fw = new \FailWatch();

		$existing = self::getByStructure($eStructure);
		$cSector = SectorLib::getByStructure($eStructure);

		$cFollowPosted = new \Collection();

		foreach((array)($input['sector'] ?? []) as $index => $sectorId) {

			// ⚠️ `postEmpty` pose toujours une première valeur vide, pour que « tout
			// décoché » se poste quand même (`FormUi::checkboxes()`). C'est le signal d'une
			// liste vide, pas une filière : la construire lèverait un refus à chaque
			// enregistrement, y compris quand des cases sont cochées.
			if($sectorId === '') {
				continue;
			}

			$eFollow = new Follow(['structure' => $eStructure]);
			$eFollow->buildIndex(['sector'], $input, $index);

			// Quand un contrôle de build() échoue, la propriété n'est pas posée du tout :
			// le fail est déjà dans le watcher, la boucle n'a qu'à passer son chemin.
			if($eFollow->offsetExists('sector') === FALSE) {
				continue;
			}

			if($cSector->offsetExists($eFollow['sector']['id']) === FALSE) {
				Follow::fail('sector.available');
				continue;
			}

			$cFollowPosted[$eFollow['sector']['id']] = $eFollow;

		}

		// Au moins une filière, comme dans le tunnel public : zéro valait « ne me
		// relancez plus », mais le geste se confond avec l'inattention, et valider vide
		// amène sur une liste de prix vide sans que rien n'explique pourquoi.
		//
		// Le nom du fail commence par la propriété, sinon lime.js ne trouve pas le champ
		// (`[data-wrapper~="sector"]`) et le message tombe dans le bandeau.
		if($cFollowPosted->empty()) {
			Follow::fail('sector.minimum');
		}

		// ⚠️ Tout est relu avant la première écriture : `ModulePage` n'ouvre aucune
		// transaction autour d'une action, et une ligne créée avant un refus resterait en
		// base sous un message d'échec.
		$fw->validate();

		foreach($cFollowPosted as $sectorId => $eFollow) {

			if(isset($existing[$sectorId])) {
				continue;
			}

			// Deux onglets ouverts sur le même écran voient la même liste : le doublon dit
			// que l'autre a déjà posé la ligne, et un suivi ne porte rien d'autre que son
			// existence.
			try {
				self::create($eFollow);
			}
			catch(\DuplicateException) {
			}

		}

		// Les clés de la collection et non `getIds()` : les suivis postés n'ont pas encore
		// d'identifiant à eux, et `getIds()` lit celui de chaque élément.
		$dropped = array_diff(array_keys($existing), $cFollowPosted->getKeys());

		if($dropped === []) {
			return;
		}

		// Lues puis supprimées une à une : ce qui vit dans le delete() du module se
		// perdrait dans une suppression par critère.
		$cFollow = Follow::model()
			->select(['id'])
			->whereStructure($eStructure)
			->whereSector('IN', $dropped)
			->getCollection();

		foreach($cFollow as $eFollow) {
			self::delete($eFollow);
		}

	}

}
?>
