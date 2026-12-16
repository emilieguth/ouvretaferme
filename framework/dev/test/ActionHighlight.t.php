<?php
namespace dev;

/**
 * Le marquage du nœud qui s'éclaire après une écriture : ce que ReloadAction, BackAction et outerHtml
 * envoient au navigateur. ajax.js en fait l'événement ajaxHighlight, que l'application écoute.
 *
 * Lancement : dev/test package=dev file=ActionHighlight
 */
class ActionHighlightTest extends \Test {

	private ?string $requestedWith = NULL;

	public function setUp(): void {

		// Les actions ne répondent en instructions qu'à une requête ajax, que la ligne de commande n'est pas.
		$property = new \ReflectionProperty(\Route::class, 'requestedWith');
		$this->requestedWith = $property->getValue();
		$property->setValue(NULL, 'ajax');

	}

	public function tearDown(): void {
		new \ReflectionProperty(\Route::class, 'requestedWith')->setValue(NULL, $this->requestedWith);
	}

	public function testReloadWithoutHighlight(): void {

		$output = $this->run(new \ReloadAction());

		$this->assertEquals([['ajaxReload', NULL, FALSE, TRUE, '']], $output['__redirect']);
		$this->assertFalse(array_key_exists('__instructions', $output), 'sans marquage ni message, la réponse ne porte aucune instruction');

	}

	public function testReloadWithHighlight(): void {

		$output = $this->run(new \ReloadAction(highlight: ['#customer-12', '#customer-presentation']));

		$this->assertEquals([['ajaxReload', NULL, FALSE, TRUE, '']], $output['__redirect']);
		$this->assertEquals([
			['highlight', [['#customer-12', '#customer-presentation']]],
		], $this->getWindowInstructions($output));

	}

	public function testHighlightAfterSuccess(): void {

		$output = $this->run(new \ReloadAction('selling', 'Sale::updated', highlight: ['#market-summary-total']));

		$this->assertEquals(['success', 'highlight'], array_column($this->getWindowInstructions($output), 0));

	}

	public function testBackWithHighlight(): void {

		$output = $this->run(new \BackAction(highlight: ['.flow-timeline-row[data-task="3"] > .flow-timeline-card']));

		$this->assertEquals([
			['moveHistory', [-1]],
			['highlight', [['.flow-timeline-row[data-task="3"] > .flow-timeline-card']]],
		], $this->getWindowInstructions($output));

	}

	public function testBackWithoutHighlight(): void {

		$output = $this->run(new \BackAction());

		$this->assertEquals([['moveHistory', [-1]]], $this->getWindowInstructions($output));

	}

	public function testOuterHtml(): void {

		$this->assertEquals(
			['qs', '#a', [['outerHtml', ['<p></p>']]]],
			new \QuerySelectorInstruction('#a')->outerHtml('<p></p>')->export(),
			'sans marquage, la charge utile reste celle d\'avant'
		);

		$this->assertEquals(
			['qs', '#a', [['outerHtml', ['<p></p>', ['highlight' => TRUE]]]]],
			new \QuerySelectorInstruction('#a')->outerHtml('<p></p>', highlight: TRUE)->export()
		);

	}

	private function run(\Action $action): array {

		ob_start();
		$action->run();

		return json_decode(ob_get_clean(), TRUE);

	}

	private function getWindowInstructions(array $output): array {

		$instructions = [];

		foreach($output['__instructions'] as $instruction) {
			if($instruction[0] === 'js') {
				$instructions = array_merge($instructions, $instruction[1]);
			}
		}

		return $instructions;

	}

}
?>
