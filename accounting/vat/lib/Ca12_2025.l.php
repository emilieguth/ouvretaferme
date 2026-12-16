<?php
namespace vat;

/**
 * Formulaire 3517-S-SD CA12/CA12E (n°11417*27), millésime 2025 — régime simplifié de déclaration.
 *
 * Diffusé en 2026 (« à renvoyer au plus tard le 5 mai 2026, clôture au 31/12/2025 »), il couvre
 * l'exercice 2025. Formules transcrites de la notice 3517-S-NOT-SD (n°51306#18).
 *
 * N'hérite du millésime 2024 que ce qui n'a pas bougé. Trois changements de fond :
 *  - la ligne 44A (contribution sur la rente infra-marginale de la production d'électricité,
 *    case 4315) disparaît, la période 4 ayant été soldée sur le millésime précédent ;
 *  - la ligne 45A (taxe sur le transport aérien de passagers, majoration en Corse, case 4324)
 *    disparaît, seule subsiste la 45B pour le transport maritime ;
 *  - les lignes 42 à 43B ventilent leur base imposable en deux colonnes, abonnements (a) et
 *    paiements à l'acte (b), dont le total porte le taux.
 *
 * Le reste des écarts avec le 11417*26 est de pur libellé (lignes 47, 94) ou d'affichage (ordre du
 * cadre V, compteurs de la ligne 70D) : cf. Ca12_2025Ui.
 */
class Ca12_2025Lib extends Ca12_2024Lib {

	public static function getYear(): int {
		return 2025;
	}

	/**
	 * Ligne 89 - tarif de la contribution sur les boissons non alcooliques, en euros par hectolitre.
	 * Redéclaré et non hérité : le II 1° de l'article 1613 quater le fixe sans l'indexer, et un
	 * changement de la loi porté sur le millésime suivant ne doit pas recalculer cette déclaration-ci.
	 * Relu dans l'article au 13/08/2026, le 11417*27 ne l'imprimant plus.
	 */
	const NON_ALCOHOLIC_BEVERAGE_PRICE = 0.54;

	/**
	 * Lignes dont la base imposable se saisit en deux colonnes, a et b. La case « Total a + b » du
	 * formulaire est la base à laquelle s'applique le taux.
	 */
	const SPLIT_BASE_FIELDS = ['4229', '4228', '4298', '4299'];

	/**
	 * Cadre IV : toutes les cases de montant, sommées ligne 55. Reprise intégrale des lignes 36 à 94
	 * du 11417*27, dans l'ordre du formulaire — les cases 4315 (ligne 44A) et 4324 (ligne 45A) n'en
	 * font plus partie.
	 */
	const ANNEX_TAX_FIELDS = [
		'4215', '4220', '4330', '4331', '4229', '4228', '4298', '4299', '4206', '4314', '4325',
		'4217', '4213', '4238', '4236', '4239', '4326', '4334', '4253', '4254', '4247', '4248',
		'4249', '4250', '4273', '4274', '4321', '4268', '4270', '4269', '4271', '4303', '4323',
		'4313', '4335', '4256', '4259', '4255', '4336', '4266', '4267', '4309', '4310', '4311',
		'4306', '4307', '4308', '4258', '4261', '4337', '4291', '4294', '4296', '4295', '4293',
		'4301', '4322',
	];

	protected static function defineComputedFields(): array {

		return array_merge(
			// La ligne 44A disparaît avec le millésime : ses cases ne sont plus calculées, donc plus
			// déclarées — une case verrouillée que rien ne remplit ne se saisit ni ne s'affiche
			array_values(array_diff(parent::defineComputedFields(), ['p4-total', 'p4-A', '4315'])),
			array_map(fn($field) => $field.'-base', self::SPLIT_BASE_FIELDS)
		);

	}

	protected static function deriveAnnex(array $values, int $precision): array {

		// La base des lignes 42 à 43B est le total des deux colonnes : la reconstituer avant de
		// laisser le millésime précédent lui appliquer son taux
		$bases = [];

		foreach(static::SPLIT_BASE_FIELDS as $field) {
			$bases[$field.'-base'] = self::sum($values, [$field.'-base-a', $field.'-base-b'], $precision);
		}

		$derived = parent::deriveAnnex(array_replace($values, $bases), $precision);

		// Ligne 44A supprimée : la contribution n'est plus ni calculée ni reportée
		unset($derived['p4-total'], $derived['p4-A'], $derived['4315']);

		return array_replace($bases, $derived);

	}

}
?>
