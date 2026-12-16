<?php
namespace dev;

/**
 * Un lecteur typé élément (`GET('x', 'pkg\Module')`, et de même `POST()`, `INPUT()`) ne rend qu'un
 * élément dont l'id a passé le contrôle de la colonne, quelle que soit la forme reçue. Une valeur en
 * tableau, `x[id]=…&x[structure]=…` dans l'adresse, rendait l'élément avec toutes ses clés : l'id
 * était une chaîne arbitraire, qu'un Lib concaténait tel quel dans une requête, et les autres
 * propriétés étaient au choix de l'appelant (incident relevé le 2026-10-25).
 *
 * Aucun de ces tests ne touche la base : le contrôle de l'id ne lit que la description du module.
 *
 * Lancement : dev/test package=dev file=ElementInput
 */
class ElementInputTest extends \Test {

	private array $getSaved = [];

	public function setUp(): void {
		$this->getSaved = $_GET;
	}

	public function tearDown(): void {
		$_GET = $this->getSaved;
	}

	public function testScalar(): void {

		$_GET['user'] = '12';
		$this->assertEquals(12, (int)GET('user', 'user\User')['id']);

		$_GET['user'] = "12') OR 1=1 OR ('";
		$this->assertEquals(TRUE, GET('user', 'user\User')->empty(), 'un id illisible rend un élément vide');

	}

	public function testArray(): void {

		$_GET['user'] = ['id' => '12', 'email' => 'x@example.com', 'role' => '1'];
		$eUser = GET('user', 'user\User');

		$this->assertEquals(12, (int)$eUser['id'], 'l\'id d\'un tableau se lit');
		$this->assertEquals(['id'], array_keys($eUser->getArrayCopy()), 'les autres clés d\'un tableau ne se lisent pas');

		$_GET['user'] = ['id' => "12') OR 1=1 OR ('"];
		$this->assertEquals(TRUE, GET('user', 'user\User')->empty(), 'l\'id d\'un tableau passe le même contrôle qu\'un id scalaire');

		$_GET['user'] = ['id' => ['12']];
		$this->assertEquals(TRUE, GET('user', 'user\User')->empty(), 'un id qui n\'est pas un scalaire rend un élément vide');

		$_GET['user'] = ['structure' => '7'];
		$this->assertEquals(TRUE, GET('user', 'user\User')->empty(), 'un tableau sans id rend un élément vide');

	}

}
?>
