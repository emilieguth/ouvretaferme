<?php

/**
 * Abstract class for all views
 */
abstract class View {

	/**
	 * List of registered views
	 *
	 * @var array
	 */
	private static $views = [];

	/**
	 * Callback function
	 */
	protected \Closure $callback;

	public function __construct(array|string|null $names, \Closure $callback) {

		if($names !== NULL) {

			if(is_string($names)) {
				$names = [$names];
			}

			foreach($names as $name) {

				if(isset(self::$views[$name])) {
					throw new Exception('Duplicate view \''.$name.'\'');
				}

				self::$views[$name] = $this;

			}

		}

		$this->callback = $callback;

	}

	/**
	 * Returns content type
	 *
	 */
	abstract public function getContentType(): string;

	abstract public function render(stdClass $data, ?Template $template = NULL): void;

	public static function get(string $name, ViewAction $action): View {

		if(isset(self::$views[$name]) === FALSE) {
			throw new Exception('View '.$name.' does not exist in '.$action->getViewFile());
		}

		return self::$views[$name];

	}

	/**
	 * Get output with the given template
	 */
	protected function getOutput(stdClass $data, ?Template $template): mixed {

		$template ??= $this->getTemplate();
		$template->setData($data);

		$callback = $this->callback;

		return $template->build(fn() => $callback->call($this, $data, $template));

	}

	protected function getTemplate(): Template {

		$parameters = (new ReflectionFunction($this->callback))->getParameters();

		if(count($parameters) !== 2) {
			throw new Exception('Callback function takes exactly 2 parameters (stdClass $data, Template $t)');
		}

		$name = $parameters[1]->getType()->getName();

		try {

			$reflection = new ReflectionClass($name);

			if($reflection->isSubclassOf('Template') === FALSE) {
				throw new Exception();
			}

			return $reflection->newInstance();

		} catch(Exception) {
			throw new Exception('Parameter 2 of callback function must be a Template object');
		}

	}

}

/**
 * Json views
 */
class JsonView extends View {

	/**
	 * Returns content type
	 *
	 */
	#[\Override]
	public function getContentType(): string {
		return 'application/json; charset=utf-8';
	}

	/**
	 * Create Json page
	 *
	 */
	#[\Override]
	public function render(stdClass $data, ?Template $template = NULL): void {

		$output = $this->getOutput($data, $template);

		echo self::formatArray($output);

	}

	/**
	 * Format an $output array to JSON
	 */
	public static function formatArray($output): string {

		// La réponse se déclare en UTF-8 : un accent échappé y prend 6 octets au lieu de 2, un émoji 12 au lieu de 4.
		// U+2028 et U+2029 restent échappés, comme PHP le fait sans JSON_UNESCAPED_LINE_TERMINATORS.
		$options = JSON_UNESCAPED_UNICODE;

		if(LIME_ENV === ENV_DEV) {
			$options |= JSON_PRETTY_PRINT;
		}

		return json_encode($output, $options);

	}

}

/**
 * HTML views
 */
class HtmlView extends View {


	/**
	 * Returns content type
	 *
	 * @return string
	 */
	#[\Override]
	public function getContentType(): string {
		return 'text/html; charset=utf-8';
	}

	#[\Override]
	public function render(stdClass $data, ?Template $template = NULL): void {
		echo $this->getOutput($data, $template);
	}

}

/**
 * Controls AJAX navigation
 */
class AdaptativeView extends View {

	#[\Override]
	public function getContentType(): string {

		return match(Route::getRequestedWith()) {

			'ajax' => 'application/json; charset=utf-8',
			default => 'text/html; charset=utf-8'

		};

	}

	#[\Override]
	public function render(stdClass $data, ?Template $template = NULL): void {

		$output = $this->getOutput($data, $template);

		echo match(Route::getRequestedWith()) {

			'ajax' => JsonView::formatArray($output),
			default => is_scalar($output) ? $output : JsonView::formatArray($output)

		};


	}

}
?>
