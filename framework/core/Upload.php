<?php
/**
 * Un fichier reçu par un formulaire, lu dans `$_FILES` : un champ seul par get(), un champ multiple
 * (`fec[]`, `files[2]`) par getList(). La forme de `$_FILES` dépend de ce que le navigateur a posté, pas
 * de ce que la page attend : un champ seul posté en liste range des tableaux là où la page lit un chemin.
 * Une forme qui n'est pas celle qu'on lit vaut donc « aucun fichier », jamais une erreur de PHP.
 *
 * Un chemin ne se lit que d'un envoi arrivé entier et passé par PHP (`is_uploaded_file()`) : posté à la
 * main, `tmp_name` désignerait n'importe quel fichier du serveur. Un test, qui ne passe pas par un envoi,
 * pose le sien par simulate().
 */
class Upload {

	// Les chemins posés par simulate(), seuls admis hors d'un envoi : vide hors d'un test
	private static array $simulated = [];

	private function __construct(
		public readonly int $error,
		public readonly string $name = '',
		private readonly string $path = '',
		public readonly int $size = 0
	) {
	}

	public static function get(string $field): Upload {
		return self::read($_FILES[$field] ?? NULL);
	}

	/**
	 * Les fichiers d'un champ multiple, sous la clé que leur donne le formulaire. Un fichier non choisi
	 * n'y figure pas, un fichier arrivé incomplet si : ok() et isTooBig() disent lequel. Un champ seul
	 * se lit comme une liste d'un fichier, sous la clé 0.
	 *
	 * `$keys` descend dans un champ répété par ligne : getList('statements', 2) lit `statements[2][]`.
	 * PHP range ces fichiers colonne par colonne, `name[2][0]`, `tmp_name[2][0]`.
	 *
	 * @return array<int|string, Upload>
	 */
	public static function getList(string $field, int|string ...$keys): array {

		$file = $_FILES[$field] ?? NULL;

		foreach($keys as $key) {

			if(is_array($file) === FALSE) {
				return [];
			}

			$file = array_map(fn($column) => is_array($column) ? ($column[$key] ?? NULL) : NULL, $file);

		}

		if(is_array($file) === FALSE) {
			return [];
		}

		if(is_array($file['error'] ?? NULL) === FALSE) {
			$upload = self::read($file);
			return $upload->exists() ? [0 => $upload] : [];
		}

		$list = [];

		foreach(array_keys($file['error']) as $key) {

			$upload = self::read([
				'error' => $file['error'][$key],
				'name' => $file['name'][$key] ?? NULL,
				'tmp_name' => $file['tmp_name'][$key] ?? NULL,
				'size' => $file['size'][$key] ?? NULL,
			]);

			if($upload->exists()) {
				$list[$key] = $upload;
			}

		}

		return $list;

	}

	private static function read(mixed $file): Upload {

		if(
			is_array($file) === FALSE or
			is_int($file['error'] ?? NULL) === FALSE or
			is_string($file['name'] ?? NULL) === FALSE or
			is_string($file['tmp_name'] ?? NULL) === FALSE or
			is_int($file['size'] ?? NULL) === FALSE
		) {
			return new Upload(UPLOAD_ERR_NO_FILE);
		}

		// Le nom vient du navigateur et ne sert qu'à l'affichage, jamais de chemin : basename() en retire
		// seulement ce qui ressemble à un répertoire
		return new Upload($file['error'], basename($file['name']), $file['tmp_name'], $file['size']);

	}

	// Un fichier a été choisi, arrivé ou non
	public function exists(): bool {
		return ($this->error !== UPLOAD_ERR_NO_FILE);
	}

	// Le fichier est arrivé entier, par un envoi
	public function ok(): bool {

		return (
			$this->error === UPLOAD_ERR_OK and
			(
				is_uploaded_file($this->path) or
				in_array($this->path, self::$simulated, TRUE)
			)
		);

	}

	// Le fichier dépassait la taille que PHP ou le formulaire admet
	public function isTooBig(): bool {
		return in_array($this->error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], TRUE);
	}

	public function getPath(): string {

		if($this->ok() === FALSE) {
			throw new Exception('Upload is not ok');
		}

		return $this->path;

	}

	public function getContent(): string {

		$content = file_get_contents($this->getPath());

		if($content === FALSE) {
			throw new Exception('Upload can not be read');
		}

		return $content;

	}

	/**
	 * Pose dans `$_FILES` un fichier reçu, pour un test : sous `$field` pour get(), et sous `$field[$key]`
	 * quand une clé est donnée, pour getList(). Le fichier s'écrit dans le répertoire temporaire et ne
	 * vaut que jusqu'à reset(), que la passe de tests appelle à la fin de chaque méthode.
	 */
	public static function simulate(string $field, string $content, string $name = 'file', int|string|null $key = NULL): void {

		// PHP_SAPI vient du processus et non de la requête, comme pour Clock::set()
		if(LIME_ENV !== ENV_DEV or PHP_SAPI !== 'cli' or Route::getRequestedWith() !== 'cli') {
			throw new Exception('Upload can only be simulated by a test');
		}

		$path = tempnam(sys_get_temp_dir(), 'lime-upload-');
		file_put_contents($path, $content);

		self::$simulated[] = $path;

		$file = [
			'name' => $name,
			'type' => '',
			'tmp_name' => $path,
			'error' => UPLOAD_ERR_OK,
			'size' => strlen($content),
		];

		if($key === NULL) {
			$_FILES[$field] = $file;
		} else {
			foreach($file as $column => $value) {
				$_FILES[$field][$column][$key] = $value;
			}
		}

	}

	public static function reset(): void {

		foreach(self::$simulated as $path) {
			if(is_file($path)) {
				unlink($path);
			}
		}

		self::$simulated = [];
		$_FILES = [];

	}

}
?>
