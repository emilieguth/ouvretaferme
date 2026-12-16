<?php
namespace structure;

/**
 * La copie de la démonstration laisse-t-elle partir ce qu'un package déclare secret ou personnel ?
 *
 * La démonstration est publique, et le dump de sa base commune se télécharge. `DemoLib` ne tient
 * pas de seconde liste : il lit la déclaration d'anonymisation (`\data\AnonymizeLib::getRules()`,
 * `getModulesTruncate()`), vide toute colonne sous une règle autre que `KEEP` et ne copie pas un
 * module vidé. Ce qui reste déclaré à la main est l'inverse, ce que la démonstration montre quand
 * même (`COPY_MODULE_SHOW`, `COPY_PROPERTY_SHOW`, `getDemoPropertiesShow()`), et c'est cet
 * inventaire-là que la sentinelle tient : une déclaration qui montre un secret, une adresse
 * électronique, un téléphone, un numéro de compte, ou qui ne désigne plus rien.
 *
 * Elle ne lit pas la base. Le type d'une colonne s'y lit donc dans le modèle, par approximation :
 * le contrôle complet est celui du rechargement, qui construit toutes ses requêtes sur le schéma
 * réel avant de démonter la démonstration de la veille (la recopie de la nuit, dans le package du bac à sable).
 *
 * Ses angles morts : une donnée personnelle rangée dans un type que
 * `\data\AnonymizeLib::TYPES_DECLARED` ne couvre pas et qu'aucune règle ne nomme, une colonne
 * classée `KEEP` à tort, et la valeur d'une colonne montrée, qui n'a pour elle qu'une raison écrite :
 * une adresse postale, un SIRET ou un nom sous `CLEAR` ou `FAKE` peuvent se déclarer montrés sans
 * que rien ici ne rougisse. Les modules écartés pour un secret non nullable vivent dans
 * des packages fermés à la publication, leur liste est tenue par la sentinelle de la recopie, dans le
 * package du bac à sable. Et elle ne lit pas les requêtes : que l'expression d'une règle y
 * remplace bien la colonne se prouve par les tests de la recopie, au même endroit, et ce que les bases reçoivent
 * par le rechargement et la mesure.
 *
 * Lancement : dev/test package=structure file=DemoAnonymizeSentinel
 */
class DemoAnonymizeSentinelTest extends \Test {

	/**
	 * Les règles sous lesquelles une colonne peut se déclarer montrée. Les autres ne se montrent pas :
	 * un secret, une adresse, un téléphone, un numéro ou un libellé de compte, qui gardent leur
	 * propre expression, et `KEEP`, qui part déjà.
	 */
	const RULES_SHOWN = [
		\data\AnonymizeSetting::CLEAR,
		\data\AnonymizeSetting::FAKE,
		\data\AnonymizeSetting::FAKE_SLUG,
		\data\AnonymizeSetting::FAKE_HASH,
	];

	/**
	 * Les débuts de type de propriété qui ont une valeur vide à écrire dans une colonne non nullable
	 * (`getEmpty()` de `\data\AnonymizeLib`) : une chaîne, un tableau, l'origine.
	 */
	const TYPES_EMPTY = ['text', 'editor', 'json', 'email', 'url', 'binary', 'sid', 'fqn', 'point'];

	/**
	 * Les colonnes que la copie écrit elle-même, par une branche qui passe avant toute règle.
	 */
	private function isWrittenBefore(string $module, string $property): bool {

		return (
			in_array($property, DemoLib::COPY_PROPERTY_ID[$module] ?? []) or
			in_array($property, DemoLib::COPY_PROPERTY_EMPTY[$module] ?? [])
		);

	}

	/**
	 * Un module vidé par l'anonymisation part-il sans que la démonstration le déclare ?
	 */
	public function testTruncatedModuleIsNotCopied(): void {

		$modules = DemoLib::getModules();
		$modulesTruncate = \data\AnonymizeLib::getModulesTruncate();

		foreach($modulesTruncate as $module => $truncate) {

			if(isset($modules[$module]) === FALSE or isset(DemoLib::COPY_MODULE_SHOW[$module])) {
				continue;
			}

			$this->assertFalse(
				DemoLib::canCopyModule($modules[$module]),
				$module." est vidé par l'anonymisation (".$truncate[1].") et part dans la démonstration publique : DemoLib::canCopyModule() doit le refuser"
			);

		}

		foreach(DemoLib::COPY_MODULE_SHOW as $module => $reason) {

			if($this->assertTrue(isset($modules[$module]), "COPY_MODULE_SHOW : le module ".$module." n'existe plus, l'entrée se retire") === FALSE) {
				continue;
			}

			$this->assertTrue(
				isset($modulesTruncate[$module]),
				"COPY_MODULE_SHOW : ".$module." n'est plus vidé par l'anonymisation, il part sans déclaration et l'entrée se retire"
			);

			$this->assertTrue(
				DemoLib::canCopyModule($modules[$module]),
				"COPY_MODULE_SHOW : ".$module." est déclaré montré et n'est pas copié, écarté par une autre liste ou par un secret non nullable : l'entrée se retire"
			);

			$this->assertTrue($reason !== '', "COPY_MODULE_SHOW : ".$module." n'a pas de raison");

		}

	}

	/**
	 * Un secret part-il dans la démonstration ?
	 *
	 * Un secret nullable part vide. Un module dont un secret est non nullable n'est pas copié.
	 */
	public function testSecretIsNotCopied(): void {

		$rules = \data\AnonymizeLib::getRules();
		$propertiesShow = DemoLib::getPropertiesShow();

		foreach(DemoLib::getModules() as $module => $m) {

			$propertiesSecretRequired = DemoLib::getPropertiesSecretRequired($m);

			if($propertiesSecretRequired !== []) {

				$this->assertFalse(
					DemoLib::canCopyModule($m),
					$module.".".implode(', ', $propertiesSecretRequired)." est un secret non nullable et son module part dans la démonstration publique : DemoLib::canCopyModule() doit le refuser"
				);

				continue;

			}

			if(DemoLib::canCopyModule($m) === FALSE) {
				continue;
			}

			foreach($rules[$module] ?? [] as $property => $rule) {

				if($rule[0] !== \data\AnonymizeSetting::SECRET or $m->hasProperty($property) === FALSE) {
					continue;
				}

				$this->assertFalse(
					isset($propertiesShow[$module][$property]),
					$module.".".$property." est un secret et la démonstration déclare le montrer : la déclaration se retire"
				);

				$this->assertEquals(
					\data\AnonymizeSetting::CLEAR,
					DemoLib::getCopyRules($m, $rules[$module], [], [])[$property][0] ?? NULL,
					$module.".".$property." est un secret et DemoLib::getCopyRules() ne le vide pas : il part dans la démonstration publique"
				);

			}

		}

	}

	/**
	 * Une colonne sous une règle autre que `KEEP`, que la démonstration ne déclare pas montrer,
	 * part-elle vide ? Un numéro ou un libellé de compte garde sa règle, qui relie les écritures.
	 */
	public function testHiddenPropertyIsCleared(): void {

		$rules = \data\AnonymizeLib::getRules();
		$propertiesShow = DemoLib::getPropertiesShow();

		foreach(DemoLib::getModules() as $module => $m) {

			if(DemoLib::canCopyModule($m) === FALSE) {
				continue;
			}

			$rulesCopy = DemoLib::getCopyRules($m, $rules[$module] ?? [], $propertiesShow[$module] ?? [], []);

			foreach($rules[$module] ?? [] as $property => $rule) {

				if(
					$rule[0] === \data\AnonymizeSetting::KEEP or
					$m->hasProperty($property) === FALSE or
					isset($propertiesShow[$module][$property])
				) {
					continue;
				}

				if(in_array($property, DemoLib::COPY_PROPERTY_FAKE[$module] ?? [])) {

					$this->assertEquals(
						\data\AnonymizeSetting::FAKE,
						$rulesCopy[$property][0] ?? NULL,
						"COPY_PROPERTY_FAKE : ".$module.".".$property." n'est pas réécrite par une règle FAKE, la seule qui donne un nom fictif : la déclaration se retire ou la règle se corrige"
					);

					continue;

				}

				$expected = match($rule[0]) {
					\data\AnonymizeSetting::ACCOUNT, \data\AnonymizeSetting::REFERENCE => $rule[0],
					default => \data\AnonymizeSetting::CLEAR,
				};

				$this->assertEquals(
					$expected,
					$rulesCopy[$property][0] ?? NULL,
					$module.".".$property." est sous une règle d'anonymisation, n'est pas déclarée montrée, et DemoLib::getCopyRules() ne la vide pas : elle part dans la démonstration publique"
				);

			}

		}

	}

	/**
	 * Chaque colonne que la démonstration déclare montrer se montre-t-elle encore, et le peut-elle ?
	 */
	public function testShownPropertyCanBeShown(): void {

		$modules = DemoLib::getModules();
		$rules = \data\AnonymizeLib::getRules();
		$propertiesExclude = DemoLib::getPropertiesExclude();

		foreach(DemoLib::getPropertiesShow() as $module => $properties) {

			if($this->assertTrue(isset($modules[$module]), "Colonnes montrées : le module ".$module." n'existe plus, sa déclaration se retire") === FALSE) {
				continue;
			}

			$m = $modules[$module];

			$this->assertTrue(
				DemoLib::canCopyModule($m),
				"Colonnes montrées : ".$module." n'est pas copié, sa déclaration ne montre rien et se retire"
			);

			$this->assertFalse(
				array_key_exists($module, \data\AnonymizeSetting::ADMIN_ROWS),
				"Colonnes montrées : ".$module." porte l'identité des comptes, aucune de ses colonnes ne se montre"
			);

			foreach($properties as $property => $reason) {

				if($this->assertTrue($m->hasProperty($property), "Colonnes montrées : ".$module.".".$property." n'existe plus, la colonne qui l'a remplacée part vide et la déclaration se retire") === FALSE) {
					continue;
				}

				$rule = $rules[$module][$property][0] ?? NULL;

				$this->assertTrue(
					in_array($rule, self::RULES_SHOWN),
					"Colonnes montrées : ".$module.".".$property." est sous la règle ".($rule ?? 'absente').", qui ne se montre pas (seules ".implode(', ', self::RULES_SHOWN)." se déclarent) : la déclaration se retire"
				);

				$this->assertFalse(
					$this->isWrittenBefore($module, $property) or in_array($property, $propertiesExclude[$module] ?? []),
					"Colonnes montrées : ".$module.".".$property." est aussi écartée de la copie, qui l'emporte : une des deux déclarations se retire"
				);

				$this->assertTrue(is_string($reason) and $reason !== '', "Colonnes montrées : ".$module.".".$property." n'a pas de raison");

			}

		}

	}

	/**
	 * Une colonne non nullable que la copie vide a-t-elle une valeur vide à recevoir ?
	 *
	 * Sans elle, le rechargement refuse de partir et la démonstration reste sur ses données de la
	 * veille.
	 */
	public function testClearedPropertyHasEmptyValue(): void {

		$rules = \data\AnonymizeLib::getRules();
		$propertiesShow = DemoLib::getPropertiesShow();
		$propertiesExclude = DemoLib::getPropertiesExclude();

		foreach(DemoLib::getModules() as $module => $m) {

			if(DemoLib::canCopyModule($m) === FALSE) {
				continue;
			}

			$rulesCopy = DemoLib::getCopyRules($m, $rules[$module] ?? [], $propertiesShow[$module] ?? [], $propertiesExclude[$module] ?? []);

			foreach($rulesCopy as $property => $rule) {

				if(
					$rule[0] !== \data\AnonymizeSetting::CLEAR or
					$m->isPropertyNull($property) or
					$this->isWrittenBefore($module, $property)
				) {
					continue;
				}

				$type = $m->getPropertyType($property);

				$this->assertTrue(
					array_any(self::TYPES_EMPTY, fn(string $prefix) => str_starts_with($type, $prefix)),
					$module.".".$property." (".$type.", non nullable) part vide dans la démonstration et son type n'a pas de valeur vide : le rechargement s'arrêterait avant de commencer. La déclarer montrée avec sa raison, ou écarter son module de la copie"
				);

			}

		}

	}

}
?>
