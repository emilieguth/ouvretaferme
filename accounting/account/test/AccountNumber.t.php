<?php
namespace account;

/**
 * Résolution d'un numéro de compte dans un plan (AccountLib::findByAccountNumber()).
 *
 * La fonction rend le compte du plan qui correspond au numéro donné, ou à défaut le plus proche de
 * ses parents : un sous-compte n'est pas toujours créé, et remonter au compte générique vaut mieux
 * que de ne rien rendre.
 *
 * Le repli est voulu, mais il ne doit venir qu'après. La boucle démarrait au numéro **amputé d'un
 * caractère** et ne testait donc jamais celui qu'on lui donnait : chercher `44551` répondait `4455`,
 * un ancêtre, alors que `44551` était bien au plan — vérifié le 2026-08-24, il l'est dans les trois
 * plans génériques et dans les vingt plans de développement.
 *
 * Le défaut était silencieux et coûteux : un appelant qui vérifie qu'un compte existe avant de
 * proposer une écriture recevait toujours oui, puisqu'un ancêtre finit toujours par répondre.
 *
 * Aucune base : le plan arrive en argument, la fonction ne requête pas.
 *
 * Lancement : dev/test package=account file=AccountNumber
 */
class AccountNumberTest extends \Test {

	public function testTheExactAccountComesFirst(): void {

		$cAccount = $this->plan(['4455', '44551', '445']);

		$this->assertEquals('44551', AccountLib::findByAccountNumber($cAccount, '44551')['class'], 'le compte exact est rendu, pas son parent');
		$this->assertEquals('44551', AccountLib::findByAccountNumber($cAccount, '44551000')['class'], 'et le numéro complet y descend aussi');

	}

	/**
	 * Le repli sur les parents reste la raison d'être de la fonction.
	 *
	 * La MSA appelle par personne et une structure tient un sous-compte 646 par exploitant, mais
	 * presque aucune ne les crée au plan : sans repli, l'écran n'aurait aucun compte à nommer.
	 */
	public function testTheClosestParentAnswersWhenTheAccountIsAbsent(): void {

		$cAccount = $this->plan(['646', '64', '6']);

		$this->assertEquals('646', AccountLib::findByAccountNumber($cAccount, '64610000')['class'], 'le sous-compte absent remonte à sa classe');
		$this->assertEquals('64', AccountLib::findByAccountNumber($this->plan(['64']), '64610000')['class'], 'et de proche en proche');

	}

	/**
	 * Un plan qui ne connaît ni le compte ni aucun de ses parents rend un élément vide.
	 *
	 * C'est ce que les appelants testent pour décider s'ils peuvent proposer une écriture. Le
	 * contrôle sait donc trouver, et sait aussi ne pas trouver — sans quoi il ne contrôlerait rien.
	 */
	public function testNothingIsFoundWhenNothingMatches(): void {

		$this->assertEquals(TRUE, AccountLib::findByAccountNumber($this->plan(['512', '607']), '44551000')->empty(), 'aucun parent au plan, aucun compte rendu');
		$this->assertEquals(TRUE, AccountLib::findByAccountNumber(new \Collection(), '44551000')->empty(), 'et un plan vide ne rend rien non plus');

	}

	/** Un plan comptable tel que `AccountLib::deferred()` le rend : indexé par classe. */
	private function plan(array $classes): \Collection {

		$cAccount = new \Collection();

		foreach($classes as $class) {
			$cAccount[$class] = new Account(['id' => 1, 'class' => $class]);
		}

		return $cAccount;

	}

}
?>
