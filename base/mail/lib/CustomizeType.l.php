<?php
namespace mail;

/**
 * Le registre des e-mails personnalisables que déclarent les packages.
 *
 * `base/mail` ne connaît aucun package métier : chacun déclare ses e-mails dans son propre Lib, et
 * répond à l'événement `getCustomizeTypes` par un observateur `lib/Mail.o.php`. Un package publié, qui
 * ne peut pas porter d'observateur au nom d'un package fermé, voit son Lib nommé par celui de `mail`
 * (`MailObserverLib`). Un package absent de l'installation ne déclare donc rien, sans que personne
 * ait à le savoir. Les 11 e-mails de la vente et de la boutique ne passent pas par ici
 * (`Customize::TYPES_SELLING`) : leur bascule fera l'objet d'un lot à part.
 *
 * Une déclaration, indexée par sa clé (stockée telle quelle dans `mailCustomize.type`) :
 * - `variables` et `blocks` : les noms, sans `@`, que le modèle peut citer. Un bloc est aussi une
 *   variable, qui porte sa version texte ;
 * - `accept` : `fn(\structure\Structure): bool`, la structure peut-elle porter cet e-mail ;
 * - `example` : `fn(\structure\Structure, \shop\Shop, int): \Element`, l'élément sur lequel le panneau
 *   montre les exemples, préparé par le Lib du package. La structure arrive entière, sans relecture à
 *   faire ; le troisième argument est l'identifiant de l'élément d'où l'on vient, 0 sans lui
 *   (`getExample()`) ;
 * - `shop`, facultatif : `TRUE` quand l'e-mail se personnalise boutique par boutique. La personnalisation
 *   porte alors la boutique, que l'exemple reçoit, et n'existe jamais sans elle ;
 * - `ui` : la classe de présentation du package, qui expose `getCustomizeTitle()`,
 *   `getCustomizeVariables()`, `getCustomizeValues()` (encodées pour le HTML, comme celles de la vente),
 *   `getCustomizeBlocks()` et `getCustomizeDefault()` (`[titre, contenu]`), toutes statiques et prenant
 *   la clé en premier argument ;
 * - `mail`, facultatif : `fn(\Element, ?string, string): array`, le rendu de l'e-mail sur le titre et le
 *   contenu en cours, quand le package garde une partie de l'e-mail hors du modèle. Le panneau l'appelle
 *   au lieu de `CustomizeUi::getMail()`, à l'exécution de la vue : elle travaille sur l'exemple et ne lit
 *   pas la base. La déclaration porte alors `label`, `fn(): string`, le libellé du champ, qui dit où
 *   le texte se place dans l'e-mail.
 *
 * Le registre ne dépend d'aucune structure ni d'aucun utilisateur : ce sont des déclarations de code,
 * identiques pour tous les tenants, d'où la mémoïsation statique sans index.
 *
 * Test : `mail/test/Customize.t.php` ; inventaire : `mail/test/MailCustomizeSentinel.t.php`.
 */
class CustomizeTypeLib {

	use \Notifiable;

	private static ?array $types = NULL;

	public static function getTypes(): array {
		return array_keys(self::load());
	}

	public static function exists(string $type): bool {
		return array_key_exists($type, self::load());
	}

	public static function get(string $type): array {

		$types = self::load();

		if(array_key_exists($type, $types) === FALSE) {
			throw new \Exception('Unknown customize type \''.$type.'\'');
		}

		return $types[$type];

	}

	public static function isByShop(string $type): bool {
		return self::get($type)['shop'];
	}

	/**
	 * `$example` est l'identifiant que le lien du panneau porte (`&example=`), 0 sans lui : l'élément
	 * d'où l'on vient, que la déclaration relit et borne elle-même.
	 */
	public static function getExample(Customize $e, int $example = 0): \Element {
		return self::get($e['type'])['example']($e['structure'], $e['shop'], $example);
	}

	public static function accept(string $type, \structure\Structure $eStructure): bool {

		if(self::exists($type) === FALSE) {
			return FALSE;
		}

		return self::get($type)['accept']($eStructure);

	}

	/**
	 * Refuse une déclaration que la personnalisation ne saurait pas servir. Pure, pour être éprouvée sur
	 * des déclarations construites par un test sans toucher au registre chargé.
	 */
	public static function check(array $types): void {

		foreach($types as $type => $declaration) {

			if(preg_match('/^[a-z0-9-]{1,40}$/', $type) !== 1) {
				throw new \Exception('Customize type \''.$type.'\' must match [a-z0-9-]{1,40}, the size of mailCustomize.type');
			}

			if(in_array($type, Customize::TYPES_SELLING, TRUE)) {
				throw new \Exception('Customize type \''.$type.'\' is already used by selling or shop');
			}

			foreach(['variables', 'blocks', 'accept', 'example', 'ui'] as $key) {
				if(array_key_exists($key, $declaration) === FALSE) {
					throw new \Exception('Customize type \''.$type.'\' misses \''.$key.'\'');
				}
			}

			if(
				($declaration['mail'] ?? NULL) !== NULL and
				($declaration['label'] ?? NULL) === NULL
			) {
				throw new \Exception('Customize type \''.$type.'\' renders its own mail and misses \'label\'');
			}

			$names = array_merge($declaration['variables'], $declaration['blocks']);

			if(count($names) !== count(array_unique($names))) {
				throw new \Exception('Customize type \''.$type.'\' declares a name twice');
			}

			// Les variables se remplacent l'une après l'autre par str_ireplace() : @customer, remplacée
			// avant @customerName, en casserait le début.
			foreach($names as $name) {
				foreach($names as $other) {
					if($name !== $other and stripos($other, $name) === 0) {
						throw new \Exception('Customize type \''.$type.'\': @'.$name.' is a prefix of @'.$other);
					}
				}
			}

		}

	}

	private static function load(): array {

		if(self::$types !== NULL) {
			return self::$types;
		}

		$types = [];

		foreach(self::notify('getCustomizeTypes') as $declarations) {

			foreach($declarations as $type => $declaration) {

				if(array_key_exists($type, $types)) {
					throw new \Exception('Customize type \''.$type.'\' is declared twice');
				}

				$types[$type] = $declaration + ['shop' => FALSE, 'mail' => NULL, 'label' => NULL];

			}

		}

		self::check($types);

		self::$types = $types;

		return self::$types;

	}

}
?>
