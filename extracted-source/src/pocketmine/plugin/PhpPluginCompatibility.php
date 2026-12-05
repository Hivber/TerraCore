<?php

namespace pocketmine\plugin;

use Composer\Semver\Semver;
use PhpParser\Error;
use PhpParser\Lexer\Emulative;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

/**
 * Conservative PHP syntax compatibility for PHAR plugins.
 * Runtime target: PHP 7.2. Only semantics-preserving, simple-variable ??= is
 * rewritten. Every other unsupported construct is rejected by target lint.
 */
class PhpPluginCompatibility{

	const PARSER_VERSION = "4.19.5";
	const CACHE_FORMAT = "1";

	public static function prepare($archive, $cacheRoot){
		if(!class_exists(\PhpParser\ParserFactory::class)){
			throw new \RuntimeException("PHP-Parser dependency is missing from the server PHAR");
		}
		$archive = realpath($archive);
		if($archive === false or !is_file($archive)){
			throw new \RuntimeException("Plugin PHAR does not exist");
		}
		$hash = hash_file("sha256", $archive);
		$key = hash("sha256", $hash . "|" . PHP_VERSION_ID . "|" . self::PARSER_VERSION . "|" . self::CACHE_FORMAT);
		$target = rtrim($cacheRoot, "/\\") . DIRECTORY_SEPARATOR . $key;
		$marker = $target . DIRECTORY_SEPARATOR . ".terracore-compat";
		if(!is_link($target) and is_file($marker) and trim((string) @file_get_contents($marker)) === $key){
			return $target;
		}
		if(!is_dir($cacheRoot) and !@mkdir($cacheRoot, 0755, true) and !is_dir($cacheRoot)){
			throw new \RuntimeException("Cannot create compatibility cache directory");
		}
		$temp = $cacheRoot . DIRECTORY_SEPARATOR . "." . $key . ".tmp-" . getmypid();
		self::removeTree($temp);
		if(!@mkdir($temp, 0755, true)){
			throw new \RuntimeException("Cannot create temporary compatibility directory");
		}

		try{
			$phar = new \Phar($archive);
			if($phar->offsetExists("composer.json")){
				$composerJson = $phar["composer.json"]->getContent();
				$manifest = json_decode($composerJson, true);
				if(json_last_error() !== JSON_ERROR_NONE or !is_array($manifest)){
					throw new \RuntimeException("Invalid composer.json in plugin PHAR: " . json_last_error_msg());
				}
				if(isset($manifest["require"]) and is_array($manifest["require"]) and array_key_exists("php", $manifest["require"])){
					$constraint = $manifest["require"]["php"];
					if(!is_string($constraint) or trim($constraint) === ""){
						throw new \RuntimeException("Invalid composer.json PHP requirement: expected a non-empty version constraint");
					}
					try{
						$runtimePhpVersion = PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION . "." . PHP_RELEASE_VERSION;
						$phpRequirementMet = Semver::satisfies($runtimePhpVersion, $constraint);
					}catch(\Throwable $e){
						throw new \RuntimeException("Invalid composer.json PHP requirement: " . $constraint, 0, $e);
					}
					if(!$phpRequirementMet){
						throw new \RuntimeException("Plugin requires PHP " . $constraint . "; current server runtime is PHP " . PHP_VERSION);
					}
				}
			}
			$prefix = "phar://" . str_replace("\\", "/", $archive) . "/";
			$iterator = new \RecursiveIteratorIterator($phar, \RecursiveIteratorIterator::SELF_FIRST);
			$totalBytes = 0;
			$parser = (new ParserFactory())->create(ParserFactory::PREFER_PHP7, new Emulative());
			$printer = new Standard();
			foreach($iterator as $entry){
				$entryPath = str_replace("\\", "/", substr($entry->getPathname(), strlen($prefix)));
				if($entryPath === "" or strpos($entryPath, "\0") !== false or $entryPath[0] === "/" or preg_match("~(^|/)\.\.?(/|$)|^[A-Za-z]:~", $entryPath)){
					throw new \RuntimeException("Unsafe path in plugin PHAR: " . $entryPath);
				}
				$destination = $temp . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $entryPath);
				if($entry->isDir()){
					if(!is_dir($destination) and !@mkdir($destination, 0755, true) and !is_dir($destination)){
						throw new \RuntimeException("Cannot create plugin cache directory: " . $entryPath);
					}
					continue;
				}
				if(method_exists($entry, "isLink") and $entry->isLink()){
					throw new \RuntimeException("Symbolic links are not allowed in plugin PHAR: " . $entryPath);
				}
				$size = $entry->getSize();
				$totalBytes += $size;
				if($totalBytes > 268435456){
					throw new \RuntimeException("Plugin PHAR expands beyond the 256 MiB safety limit");
				}
				if(!is_dir(dirname($destination)) and !@mkdir(dirname($destination), 0755, true) and !is_dir(dirname($destination))){
					throw new \RuntimeException("Cannot create plugin cache directory");
				}
				$input = @fopen($entry->getPathname(), "rb");
				$output = @fopen($destination, "wb");
				if($input === false or $output === false){
					if(is_resource($input)) fclose($input);
					if(is_resource($output)) fclose($output);
					throw new \RuntimeException("Cannot copy plugin archive entry: " . $entryPath);
				}
				while(!feof($input)){
					$chunk = fread($input, 1048576);
					if($chunk === false or ($chunk !== "" and fwrite($output, $chunk) !== strlen($chunk))){
						fclose($input); fclose($output);
						throw new \RuntimeException("Failed copying plugin archive entry: " . $entryPath);
					}
				}
				fclose($input);
				fclose($output);
				if(strtolower(pathinfo($entryPath, PATHINFO_EXTENSION)) === "php"){
					$source = file_get_contents($destination);
					try{
						$ast = $parser->parse($source);
						$traverser = new NodeTraverser();
						$traverser->addVisitor(new class extends NodeVisitorAbstract{
							public function leaveNode(Node $node){
								if($node instanceof Expr\AssignOp\Coalesce){
									if(!$node->var instanceof Expr\Variable or !is_string($node->var->name)){
										throw new \RuntimeException("Unsupported ??= target; only simple variables can be converted safely");
									}
									$left = clone $node->var;
									$right = clone $node->expr;
									return new Expr\Assign($node->var, new Expr\BinaryOp\Coalesce($left, $right));
								}
								return null;
							}
						});
						$ast = $traverser->traverse($ast);
						$converted = $printer->prettyPrintFile($ast);
						token_get_all($converted, TOKEN_PARSE);
						if(file_put_contents($destination, $converted) === false){
							throw new \RuntimeException("Cannot write converted PHP file");
						}
					}catch(\Throwable $e){
						throw new \RuntimeException("PHP compatibility rejected " . $entryPath . ": " . $e->getMessage(), 0, $e);
					}
				}
			}
			if(file_put_contents($temp . DIRECTORY_SEPARATOR . ".terracore-compat", $key) === false){
				throw new \RuntimeException("Cannot write compatibility cache marker");
			}
			if(is_dir($target)){
				self::removeTree($target);
			}
			if(!@rename($temp, $target)){
				throw new \RuntimeException("Cannot atomically publish compatibility cache");
			}
			return $target;
		}catch(\Throwable $e){
			self::removeTree($temp);
			throw $e;
		}
	}

	private static function removeTree($path){
		// Never traverse a symlink when cleaning a cache path.
		if(is_link($path)){
			@unlink($path);
			return;
		}
		if(!is_dir($path)){
			if(is_file($path)) @unlink($path);
			return;
		}
		$items = new \FilesystemIterator($path);
		foreach($items as $item){
			if($item->isDir() and !$item->isLink()) self::removeTree($item->getPathname());
			else @unlink($item->getPathname());
		}
		@rmdir($path);
	}
}
