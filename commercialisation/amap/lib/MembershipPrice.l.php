<?php
namespace amap;

class MembershipPriceLib extends MembershipPriceCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name', 'amount'];
	}

	public static function getByAmap(\structure\Structure $eStructure): \Collection {

		$eStructure->expects(['id']);

		return MembershipPrice::model()
			->select(MembershipPrice::getSelection())
			->whereAmap($eStructure)
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Les lignes postées par la page Cotisation, construites une à une par `buildIndex()`, qui nomme
	 * un refus d'après sa ligne. Une ligne sans nom ni montant est écartée avant : elle est la ligne
	 * vide que la page offre quand l'AMAP n'a aucun tarif, et ne rien y écrire veut dire « aucun ».
	 *
	 * Deux tarifs ne portent pas le même nom, parce que c'est le nom que la demande et l'adhésion
	 * figent : deux tarifs homonymes ne se distingueraient plus sur l'écran du bureau.
	 */
	public static function prepareByInput(\structure\Structure $eStructure, array $names, array $amounts): \Collection {

		$cMembershipPrice = new \Collection();
		$names = array_map(fn($name) => is_string($name) ? $name : '', $names);
		$amounts = array_map(fn($amount) => is_string($amount) ? $amount : '', $amounts);

		$indexes = array_unique([...array_keys($names), ...array_keys($amounts)]);
		$seen = [];

		foreach($indexes as $index) {

			if(trim($names[$index] ?? '') === '' and trim($amounts[$index] ?? '') === '') {
				continue;
			}

			$eMembershipPrice = new MembershipPrice([
				'amap' => $eStructure
			]);

			$eMembershipPrice->buildIndex(self::getPropertiesCreate(), ['name' => $names, 'amount' => $amounts], $index);

			if($eMembershipPrice->offsetExists('name')) {

				$key = mb_strtolower($eMembershipPrice['name']);

				if(in_array($key, $seen, TRUE)) {
					MembershipPrice::fail('name.duplicate', wrapper: 'name['.$index.']');
				}

				$seen[] = $key;

			}

			$cMembershipPrice->append($eMembershipPrice);

		}

		if($cMembershipPrice->count() > MembershipPrice::LIMIT) {
			MembershipPrice::fail('tooMany');
		}

		return $cMembershipPrice;

	}

	/**
	 * Aligne les tarifs de l'AMAP sur la liste reçue, dans son ordre : les lignes existantes sont
	 * réécrites sur place, dans l'ordre de leur création, celles qui manquent sont créées, celles en
	 * trop retirées. L'ordre de saisie reste ainsi celui des identifiants, qui est l'ordre de lecture.
	 *
	 * Aucune demande ni adhésion ne pointe un tarif : elles en figent le nom et le montant, et une
	 * ligne réécrite ou retirée ne change rien à ce qu'elles portent.
	 */
	public static function synchronize(\structure\Structure $eStructure, \Collection $cMembershipPrice): void {

		MembershipPrice::model()->beginTransaction();

			$existing = iterator_to_array(self::getByAmap($eStructure), FALSE);

			foreach($cMembershipPrice as $eMembershipPrice) {

				$eMembershipPriceExisting = array_shift($existing);

				if($eMembershipPriceExisting === NULL) {
					self::create($eMembershipPrice);
				} else {
					$eMembershipPrice['id'] = $eMembershipPriceExisting['id'];
					self::update($eMembershipPrice, ['name', 'amount']);
				}

			}

			foreach($existing as $eMembershipPriceExisting) {
				self::delete($eMembershipPriceExisting);
			}

		MembershipPrice::model()->commit();

	}

}
?>
