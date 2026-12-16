<?php
namespace vat;

/**
 * Toute case dont le serveur impose la valeur doit être déclarée comme calculée.
 *
 * getComputedFields() est la source unique : elle verrouille la case à l'écran (data-computed dans
 * vat-cerfa.js) et fait ignorer le POST à l'enregistrement. Une case que derive() écrase sans être
 * déclarée reste donc modifiable à l'écran, et la saisie de l'utilisateur disparaît au recalcul
 * suivant — sans un mot. Le montant final reste juste, mais ce qu'il a tapé n'existe plus.
 *
 * Le contrôle est comportemental et ne touche qu'à l'API publique : on sert une valeur sentinelle à
 * chaque case, et toute case qui ne la rend pas est autoritaire, donc à déclarer.
 *
 * Test purement unitaire, sans base de données. Il balaie tous les millésimes du registre : un
 * nouveau formulaire est couvert dès son inscription dans VatSetting::CERFA_VERSIONS.
 *
 * Lancement : dev/test package=vat file=ComputedFields
 */
class ComputedFieldsTest extends \Test {

	/** Valeur qu'aucun calcul ne peut produire à partir d'un contexte vide */
	const SENTINEL = 987654;

	private function context(): array {

		return [
			'vatZone' => \product\ProductSetting::VAT_ZONE_FR,
			'sales' => [],
			'taxes' => [],
			'previousCredit' => 0,
			'cashLedgerSaleTax' => 0.0,
			'refundMinimum' => VatSetting::REFUND_MINIMUM_ANNUAL,
			'raw' => [
				'dutyFreePurchase' => 0.0,
				'exportations' => 0.0,
				'intracom' => 0.0,
				'otherNonTaxable' => 0.0,
			],
			'intracom' => [
				'base' => ['goods' => [], 'services' => []],
				'tax' => ['goods' => [], 'services' => []],
			],
			'assetDisposal' => ['base' => [], 'tax' => []],
			// Retraits passés au journal, puis apports et retraits que seule leur fiche porte (RawLib::assetInKindFromSheet())
			'assetWithdrawal' => ['base' => [], 'tax' => []],
			'selfConsumption' => ['base' => [], 'tax' => []],
			'assetInKindSheet' => [
				\asset\Asset::CONTRIBUTION => ['base' => [], 'tax' => []],
				\asset\Asset::WITHDRAWAL => ['base' => [], 'tax' => []],
			],
			'vatReversal' => 0.0,
		];

	}

	/**
	 * @param class-string<CerfaLib> $class
	 * @return array<string> Cases dont derive() impose la valeur, mais que getComputedFields() ne
	 *                       déclare pas
	 */
	private function getUndeclared(string $class): array {

		$context = $this->context();
		$declared = array_flip($class::getComputedFields());

		$undeclared = [];

		foreach($class::compute($context) as $field => $value) {

			// Les cases servies en série (propriete[0], propriete[1]...) remontent en tableau et ne
			// se comparent pas à une sentinelle numérique
			if(is_array($value)) {
				continue;
			}

			if(isset($declared[$field])) {
				continue;
			}

			$computed = $class::compute($context, [$field => self::SENTINEL]);

			// La sentinelle a survécu : la case est bien laissée à l'utilisateur
			if((float)($computed[$field] ?? 0) === (float)self::SENTINEL) {
				continue;
			}

			$undeclared[] = $field;

		}

		return $undeclared;

	}

	public function testEveryDerivedFieldIsDeclaredAsComputed(): void {

		foreach(VatSetting::CERFA_VERSIONS as $type => $versions) {

			foreach($versions as $year => $class) {

				$this->assertEquals(
					[],
					$this->getUndeclared($class),
					$type.' '.$year.' : cases imposées par le calcul mais non déclarées'
				);

			}

		}

	}

	/**
	 * Le pendant : une case déclarée calculée doit vraiment l'être, sans quoi le formulaire la
	 * verrouille à l'écran alors que rien ne la remplit — l'utilisateur ne peut ni la saisir ni la
	 * voir se calculer.
	 */
	public function testEveryDeclaredFieldIsActuallyComputed(): void {

		$context = $this->context();

		foreach(VatSetting::CERFA_VERSIONS as $type => $versions) {

			foreach($versions as $year => $class) {

				/** @var class-string<CerfaLib> $class */
				$locked = [];

				foreach($class::getComputedFields() as $field) {

					$computed = $class::compute($context, [$field => self::SENTINEL]);

					// Une case déclarée calculée que compute() ne rend pas du tout est un reliquat :
					// un millésime a retiré la ligne sans retirer la case de la liste. Elle échappe
					// au contrôle par sentinelle — celle-ci est écartée d'entrée, justement parce
					// que la case est déclarée — d'où ce test d'existence, qui la voit.
					if(array_key_exists($field, $computed) === FALSE) {
						$locked[] = $field;
						continue;
					}

					$value = $computed[$field];

					if(is_array($value)) {
						continue;
					}

					// La sentinelle a traversé : la case est verrouillée pour rien
					if((float)($value ?? 0) === (float)self::SENTINEL) {
						$locked[] = $field;
					}

				}

				$this->assertEquals([], $locked, $type.' '.$year.' : cases déclarées calculées que rien ne calcule');

			}

		}

	}

}
?>
