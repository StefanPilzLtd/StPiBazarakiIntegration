<?php declare(strict_types=1);
$finder = PhpCsFixer\Finder::create()->in([__DIR__ . '/src', __DIR__ . '/tests'])->name('*.php');
return (new PhpCsFixer\Config())->setRiskyAllowed(true)->setRules(['@PSR12' => true, 'declare_strict_types' => true, 'single_quote' => true, 'no_unused_imports' => true, 'ordered_imports' => true, 'array_syntax' => ['syntax' => 'short'], 'binary_operator_spaces' => ['default' => 'single_space'], 'method_argument_space' => ['on_multiline' => 'ensure_fully_multiline'], 'blank_line_after_opening_tag' => true, 'phpdoc_separation' => true])->setFinder($finder);
