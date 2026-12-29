<?php
// app/v1/services/AssessmentDocParser.php — parses a fixed-template .docx (or .txt) into assessment
// questions for AssessmentService::asm_add_question(). No new Composer dependency: a .docx is just a zip
// of XML, so we pull text straight out of word/document.xml with ZipArchive.
//
// Template:
//   Q1. Question text here [TYPE: mcq]
//   A) Option one
//   B) Option two *
//   C) Option three
//
//   Q2. Question text [TYPE: multi_select]
//   A) Option one *
//   B) Option two
//   C) Option three *
//
//   Q3. Question text [TYPE: short]
// A leading "*" (or trailing, as above) on an option line marks it correct.

if (!function_exists('asm_extract_docx_text')) {
    function asm_extract_docx_text(string $path): string
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Could not open the document — is it a valid .docx file?');
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xml === false) {
            throw new RuntimeException('Not a Word document (missing word/document.xml).');
        }
        $xml = preg_replace('/<\/w:p>/', "\n", $xml);
        $xml = preg_replace('/<w:tab\/>/', "\t", $xml);
        $text = strip_tags($xml);
        return html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}

if (!function_exists('asm_parse_document')) {
    /** @return array<int,array{type:string,text:string,options:array<int,array{text:string,correct:bool}>}> */
    function asm_parse_document(string $path): array
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $text = $ext === 'docx' ? asm_extract_docx_text($path) : (string) file_get_contents($path);

        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn($l) => $l !== ''));
        $questions = [];
        $current = null;
        $lineNo = 0;

        foreach ($lines as $line) {
            $lineNo++;
            if (preg_match('/^Q\d*\.\s*(.+?)\s*\[\s*TYPE:\s*(mcq|multi_select|short)\s*\]\s*$/i', $line, $m)) {
                if ($current) $questions[] = $current;
                $type = strtolower($m[2]) === 'short' ? 'short_answer' : strtolower($m[2]);
                $current = ['type' => $type, 'text' => $m[1], 'options' => []];
                continue;
            }
            if (preg_match('/^[A-Za-z]\)\s*(.+)$/', $line, $m)) {
                if (!$current) {
                    throw new RuntimeException("Line {$lineNo}: an option appears before any question line (missing \"Q1. ... [TYPE: mcq]\"?).");
                }
                if (in_array($current['type'], ['mcq', 'multi_select'], true)) {
                    $optText = trim($m[1]);
                    $correct = false;
                    if (preg_match('/^\*\s*(.+)$/', $optText, $om) || preg_match('/^(.+?)\s*\*$/', $optText, $om)) {
                        $correct = true;
                        $optText = trim($om[1]);
                    }
                    $current['options'][] = ['text' => $optText, 'correct' => $correct];
                }
                continue;
            }
            // anything else is ignored (blank-line separators, stray template notes)
        }
        if ($current) $questions[] = $current;

        if (!$questions) {
            throw new RuntimeException('No questions found. Make sure each question line ends with "[TYPE: mcq]", "[TYPE: multi_select]" or "[TYPE: short]".');
        }
        foreach ($questions as $i => $q) {
            if (in_array($q['type'], ['mcq', 'multi_select'], true)) {
                if (count($q['options']) < 2) {
                    throw new RuntimeException('Question ' . ($i + 1) . ' ("' . $q['text'] . '") needs at least 2 options.');
                }
                if (!array_filter($q['options'], fn($o) => $o['correct'])) {
                    throw new RuntimeException('Question ' . ($i + 1) . ' ("' . $q['text'] . '") has no option marked correct with "*".');
                }
            }
        }
        return $questions;
    }
}
