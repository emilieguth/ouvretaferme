<?php
namespace block;

/**
 * Ce que l'usage pose autour d'un bloc lu (`BlockUi`, `$around`) atteint chaque bloc, à toute
 * profondeur : au premier niveau, dans le corps d'une Section, d'un Encadré, d'un volet et d'un
 * onglet. Sans lui, la lecture est celle d'avant. Les blocs sont construits en mémoire : la lecture
 * ne demande rien à la base.
 *
 * Lancement : dev/test package=block file=BlockAround
 */
class BlockAroundTest extends \Test {

	public function testAround(): void {

		$text = fn(int $id) => new Block(['id' => $id, 'type' => BlockTypeLib::TEXT, 'content' => '<main><p>Texte '.$id.'</p></main>', 'anchor' => NULL, 'cBlock' => new \Collection()]);
		$container = fn(int $id, string $type, array $properties, array $cBlock) => new Block(['id' => $id, 'type' => $type, 'cBlock' => new \Collection($cBlock)] + $properties + ['anchor' => NULL]);
		$panel = fn(int $id, string $parentType, array $cBlock) => $container($id, BlockTypeLib::PANEL, ['parentType' => $parentType, 'variant' => BlockTypeLib::PLAIN, 'title' => 'Volet '.$id, 'content' => NULL], $cBlock);

		$cBlock = new \Collection([
			1 => $text(1),
			10 => $container(10, BlockTypeLib::CALLOUT, ['variant' => 'info', 'title' => NULL, 'content' => NULL], [2 => $text(2)]),
			20 => $container(20, BlockTypeLib::ACCORDION, [], [21 => $panel(21, BlockTypeLib::ACCORDION, [3 => $text(3)])]),
			30 => $container(30, BlockTypeLib::TABS, [], [31 => $panel(31, BlockTypeLib::TABS, [4 => $text(4)])]),
			40 => $container(40, BlockTypeLib::SECTION, ['variant' => BlockTypeLib::CARD, 'settings' => ['kicker' => NULL], 'title' => 'Section', 'anchor' => NULL], [5 => $text(5)]),
		]);

		$around = fn(Block $eBlock, string $read) => ($eBlock['type'] === BlockTypeLib::TEXT) ? '<div class="around" data-id="'.$eBlock['id'].'">'.$read.'</div>' : $read;

		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.new BlockUi($around)->render($cBlock), LIBXML_NOERROR);

		$ids = [];
		$texts = [];

		foreach($document->querySelectorAll('[data-id]') as $node) {
			$ids[] = (int)$node->getAttribute('data-id');
			$texts[] = $node->querySelector('p')?->textContent;
		}

		$this->assertEquals([1, 2, 3, 4, 5], $ids, 'chaque texte est enveloppé une fois : premier niveau, Encadré, volet, onglet, Section');
		$this->assertEquals(['Texte 1', 'Texte 2', 'Texte 3', 'Texte 4', 'Texte 5'], $texts, 'chaque enveloppe porte la lecture de son propre bloc, et d\'aucun autre');

		$this->assertFalse(str_contains(new BlockUi()->render($cBlock), 'class="around"'), 'sans $around, la lecture n\'enveloppe rien');

	}

}
