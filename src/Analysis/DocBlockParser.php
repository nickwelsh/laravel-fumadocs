<?php

declare(strict_types=1);

namespace LaravelFumadocs\Analysis;

use LaravelFumadocs\Data\DocBlock;

final class DocBlockParser
{
    public function parse(?string $comment): DocBlock
    {
        if ($comment === null || trim($comment) === '') {
            return new DocBlock;
        }

        $body = preg_replace('/^\\s*\\/\\*\\*|\\*\\/\\s*$/', '', $comment) ?? '';
        $lines = preg_split('/\\R/', $body) ?: [];
        $clean = array_map(
            static fn (string $line): string => trim((string) preg_replace('/^\\s*\\* ?/', '', $line)),
            $lines,
        );

        $prose = [];
        $parameters = [];
        $parameterTypes = [];
        $throws = [];
        $see = [];
        $returns = null;
        $returnType = null;
        $varType = null;
        $deprecated = null;
        $internal = false;

        foreach ($clean as $line) {
            if (! str_starts_with($line, '@')) {
                $prose[] = $line;

                continue;
            }

            if (preg_match('/^@param\\s+(\\S+)\\s+\\$(\\S+)\\s*(.*)$/', $line, $matches) === 1) {
                $parameterTypes[$matches[2]] = trim($matches[1]);
                $parameters[$matches[2]] = trim($matches[3]);
            } elseif (preg_match('/^@return\\s+(\\S+)\\s*(.*)$/', $line, $matches) === 1) {
                $returnType = trim($matches[1]);
                $returns = trim($matches[2]);
            } elseif (preg_match('/^@var\\s+(\\S+)/', $line, $matches) === 1) {
                $varType = trim($matches[1]);
            } elseif (preg_match('/^@throws\\s+(\\S+)(?:\\s+(.*))?$/', $line, $matches) === 1) {
                $throws[] = trim($matches[1].(isset($matches[2]) ? ' '.$matches[2] : ''));
            } elseif (preg_match('/^@see\\s+(.+)$/', $line, $matches) === 1) {
                $see[] = trim($matches[1]);
            } elseif (preg_match('/^@deprecated(?:\\s+(.*))?$/', $line, $matches) === 1) {
                $deprecated = trim($matches[1] ?? '');
            } elseif ($line === '@internal' || str_starts_with($line, '@internal ')) {
                $internal = true;
            }
        }

        while (($prose[0] ?? null) === '') {
            array_shift($prose);
        }
        while ($prose !== [] && end($prose) === '') {
            array_pop($prose);
        }

        $paragraphs = preg_split('/\\n\\s*\\n/', implode("\n", $prose), 2) ?: [];

        return new DocBlock(
            summary: trim(str_replace("\n", ' ', $paragraphs[0] ?? '')),
            description: trim($paragraphs[1] ?? ''),
            parameters: $parameters,
            parameterTypes: $parameterTypes,
            returns: $returns,
            returnType: $returnType,
            varType: $varType,
            throws: $throws,
            see: $see,
            deprecated: $deprecated,
            internal: $internal,
        );
    }
}
