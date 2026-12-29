<?php
require_once __DIR__ . '/report_actions.php';

function ai_layout_doc_types(): array {
    return [
        'trialbalance'     => 'Trial Balance',
        'incomestatement'  => 'Income Statement',
        'balancesheet'     => 'Balance Sheet',
        'cashflow'         => 'Cash Flow Statement',
        'vatreport'        => 'VAT Report',
        'client_invoice'   => 'Client Invoice',
        'client_process'   => 'Client Process / Job Card / Delivery Note',
        'client_request'   => 'Client Request / Quote / Estimate',
        'client_statement' => 'Client Statement',
        'bankstatment'     => 'Bank Statement',
        'receipts_report'  => 'Receipts Report',
        'supplier_invoice'   => 'Supplier Invoice',
        'purchase_order'     => 'Purchase Order',
        'goods_receipt'      => 'Goods Receipt',
        'supplier_statement' => 'Supplier Statement',
    ];
}

function ai_resolve_layout_doc_type(string $input): ?string {
    $types = ai_layout_doc_types();
    $raw = trim($input);
    if ($raw === '') return null;
    if (isset($types[$raw])) return $raw;
    $fold = static function (string $s): string {
        return preg_replace('/[^a-z0-9]/', '', strtolower($s));
    };
    $foldedInput = $fold($raw);
    if ($foldedInput !== '') {
        foreach ($types as $key => $label) {
            if ($fold($key) === $foldedInput) return $key;
        }
    }
    $lowerInput = strtolower($raw);
    foreach ($types as $key => $label) {
        if (strtolower($label) === $lowerInput) return $key;
    }
    $synonyms = [
        'invoice'                     => 'client_invoice',
        'statement'                   => 'client_statement',
        'quote'                       => 'client_request',
        'estimate'                    => 'client_request',
        'proforma'                    => 'client_request',
        'jobcard'                     => 'client_process',
        'deliverynote'                => 'client_process',
        'bankstatement'               => 'bankstatment',
        'vat'                         => 'vatreport',
        'receipts'                    => 'receipts_report',
        'receipt'                     => 'receipts_report',
    ];
    if (isset($synonyms[$foldedInput])) return $synonyms[$foldedInput];
    return null;
}

function ai_layout_object_schema(): array {
    $base = [
        'z'       => 'number',
        'visible' => 'boolean',
        'locked'  => 'boolean',
    ];
    $tableMixin = [
        'border'      => 'object',
        'headerStyle' => 'object',
        'dataStyle'   => 'object',
    ];
    $schema = [];
    $schema['CFTable'] = [
        'required' => ['id', 'type'],
        'fields' => array_merge($base, $tableMixin, [
            'id' => 'number', 'type' => 'string', 'x' => 'number', 'y' => 'number',
            'width' => 'number', 'height' => 'number', 'columns' => 'object', 'bind' => 'string',
        ]),
    ];
    $schema['Image'] = [
        'required' => ['id', 'type'],
        'fields' => array_merge($base, [
            'id' => 'number', 'type' => 'string', 'image' => 'string', 'imgType' => 'string',
            'x' => 'number', 'y' => 'number', 'width' => 'number', 'height' => 'number', 'bind' => 'string',
        ]),
    ];
    $schema['Cell'] = [
        'required' => ['id', 'type'],
        'fields' => array_merge($base, [
            'id' => 'number', 'type' => 'string', 'x' => 'number', 'y' => 'number',
            'width' => 'number', 'height' => 'number', 'value' => 'string', 'fontFamily' => 'string',
            'fontStyle' => 'string', 'fontSize' => 'number', 'align' => 'string', 'color' => 'string',
            'textColor' => 'string', 'border' => 'object', 'fill' => 'object', 'bind' => 'string',
        ]),
    ];
    $schema['Line'] = [
        'required' => ['id', 'type'],
        'fields' => array_merge($base, [
            'id' => 'number', 'type' => 'string', 'x1' => 'number', 'y1' => 'number',
            'x2' => 'number', 'y2' => 'number', 'color' => 'string', 'lineWidth' => 'number', 'bind' => 'string',
        ]),
    ];
    $schema['Text'] = [
        'required' => ['id', 'type'],
        'fields' => array_merge($base, [
            'id' => 'number', 'type' => 'string', 'x' => 'number', 'y' => 'number', 'value' => 'string',
            'fontFamily' => 'string', 'fontStyle' => 'string', 'fontSize' => 'number',
            'color' => 'string', 'bind' => 'string',
        ]),
    ];
    $schema['TBTable'] = [
        'required' => ['id', 'type'],
        'fields' => array_merge($base, $tableMixin, [
            'id' => 'number', 'type' => 'string', 'x' => 'number', 'y' => 'number',
            'width' => 'number', 'height' => 'number', 'colors' => 'object', 'columns' => 'object',
            'dataHierarchy' => 'boolean', 'dataMulticolor' => 'boolean', 'hideAcctType' => 'boolean',
            'hideCode' => 'boolean', 'hideNoBalance' => 'boolean', 'bind' => 'string',
        ]),
    ];
    $schema['ISTable'] = [
        'required' => ['id', 'type'],
        'fields' => array_merge($base, $tableMixin, [
            'id' => 'number', 'type' => 'string', 'x' => 'number', 'y' => 'number',
            'width' => 'number', 'height' => 'number', 'colors' => 'object', 'columns' => 'object',
            'dataHierarchy' => 'boolean', 'dataMulticolor' => 'boolean', 'hideNoBalance' => 'boolean',
            'bind' => 'string',
        ]),
    ];
    $schema['BSTable'] = [
        'required' => ['id', 'type'],
        'fields' => array_merge($base, $tableMixin, [
            'id' => 'number', 'type' => 'string', 'x' => 'number', 'y' => 'number',
            'width' => 'number', 'height' => 'number', 'colors' => 'object', 'columns' => 'object',
            'dataHierarchy' => 'boolean', 'dataMulticolor' => 'boolean', 'hideAcctType' => 'boolean',
            'hideCode' => 'boolean', 'hideNoBalance' => 'boolean',
        ]),
    ];
    $schema['VRTable'] = [
        'required' => ['id', 'type'],
        'fields' => array_merge($base, $tableMixin, [
            'id' => 'number', 'type' => 'string', 'x' => 'number', 'y' => 'number',
            'width' => 'number', 'height' => 'number', 'sections' => 'object', 'columns' => 'object',
            'summaryOnly' => 'boolean', 'bind' => 'string',
        ]),
    ];
    return $schema;
}

function ai_layout_extended_type_fields(): array {
    return [
        'BSRTable' => ['borderColor', 'borderShow', 'borderWidth', 'dataFill', 'dataFillColor', 'dataFillColor2', 'dataFontColor', 'dataFontFam', 'dataFontSize', 'dataFontSty', 'headerFill', 'headerFillColor', 'headerFontColor', 'headerFontFam', 'headerFontSize', 'headerFontSty', 'height', 'id', 'type', 'width', 'x', 'y'],

        'ClientInvoice_AttentionName' => ['align', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillColor', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'lineWidth', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientInvoice_AttentionNumber' => ['align', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillColor', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'lineWidth', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientInvoice_ClientCode' => ['align', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillColor', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'lineWidth', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientInvoice_ClientEmail' => ['align', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillColor', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'lineWidth', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientInvoice_ClientInfo' => ['align', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillColor', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'lineHeight', 'lineWidth', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientInvoice_ClientName' => ['align', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillColor', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'lineWidth', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientInvoice_ClientPhone' => ['align', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillColor', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'lineWidth', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientInvoice_Date' => ['align', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillColor', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'lineWidth', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientInvoice_DocType' => ['align', 'bind', 'borderB', 'borderL', 'borderT', 'drawColor', 'fill', 'fillColor', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'labelCreditNote', 'labelInvoice', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientInvoice_DueDate' => ['align', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillColor', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'lineWidth', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientInvoice_InvoiceNumber' => ['align', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillColor', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'lineWidth', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientInvoice_ItemsTable' => ['bind', 'borderColor', 'borderWidth', 'currencyDecimals', 'currencySymbol', 'dataFill', 'dataFillColor', 'dataFillColor2', 'dataFontColor', 'dataFontFamily', 'dataFontSize', 'dataFontStyle', 'headerFill', 'headerFillColor', 'headerFontColor', 'headerFontFamily', 'headerFontSize', 'headerFontStyle', 'height', 'id', 'labelDesc', 'labelLineTotal', 'labelPrice', 'labelQty', 'labelVAT', 'lineHeight', 'showBorders', 'showVATColumn', 'type', 'width', 'x', 'y'],
        'ClientInvoice_Note' => ['align', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'fill', 'fillColor', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'lineHeight', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientInvoice_TotalsTable' => ['bind', 'borderColor', 'borderWidth', 'currencyDecimals', 'currencySymbol', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'labelGrandTotal', 'labelSubtotal', 'labelVatTotal', 'lineHeight', 'showBorders', 'textColor', 'type', 'width', 'x', 'y'],

        'ClientProcess_AttentionName' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientProcess_AttentionNumber' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientProcess_ClientCode' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientProcess_ClientEmail' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientProcess_ClientInfo' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineHeight', 'lineWidth', 'maxHeight', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientProcess_ClientName' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientProcess_ClientPhone' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientProcess_Date' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientProcess_DocType' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'labelDeliveryNote', 'labelJobCard', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientProcess_Note' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineHeight', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientProcess_ProcessNumber' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],

        'ClientRequest_AttentionName' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientRequest_AttentionNumber' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientRequest_ClientCode' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientRequest_ClientEmail' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientRequest_ClientInfo' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineHeight', 'lineWidth', 'maxHeight', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientRequest_ClientName' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientRequest_ClientPhone' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientRequest_Date' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientRequest_DocType' => ['align', 'b', 'b_border', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'g_border', 'height', 'id', 'labelEstimate', 'labelProForma', 'labelQuote', 'lineWidth', 'r', 'r_border', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientRequest_ItemsTable' => ['bind', 'borderColor', 'borderWidth', 'colWidths', 'currencyDecimals', 'currencyLocale', 'currencySymbol', 'dataFill', 'dataFillColor', 'dataFillColor2', 'dataFontColor', 'dataFontFamily', 'dataFontSize', 'dataFontStyle', 'headerFill', 'headerFillColor', 'headerFontColor', 'headerFontFamily', 'headerFontSize', 'headerFontStyle', 'height', 'id', 'labelDesc', 'labelLineTotal', 'labelPrice', 'labelQty', 'labelVAT', 'lineHeight', 'qtyForceInteger', 'showBorders', 'showVATColumn', 'type', 'width', 'x', 'y'],
        'ClientRequest_Note' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineHeight', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientRequest_RequestNumber' => ['align', 'b', 'bind', 'borderB', 'borderL', 'borderR', 'borderT', 'drawColor', 'fill', 'fillB', 'fillColor', 'fillG', 'fillR', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'lineWidth', 'r', 'textB', 'textColor', 'textG', 'textR', 'type', 'value', 'width', 'x', 'y'],
        'ClientRequest_TotalsTable' => ['b', 'bind', 'borderColor', 'borderWidth', 'currencyDecimals', 'currencyLocale', 'currencySymbol', 'fontFamily', 'fontSize', 'fontStyle', 'g', 'height', 'id', 'labelGrandTotal', 'labelSubtotal', 'labelVatTotal', 'lineHeight', 'r', 'showBorders', 'textB', 'textColor', 'textG', 'textR', 'type', 'width', 'x', 'y'],

        'ClientStatement_AgingTable' => ['bind', 'borderWidth', 'currencySymbol', 'fontFamily', 'fontSize', 'headerColor', 'height', 'id', 'showBorders', 'type', 'valueColor', 'width', 'x', 'y'],
        'ClientStatement_ClientCode' => ['align', 'bind', 'borderB', 'borderT', 'drawColor', 'fill', 'fillColor', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'lineWidth', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientStatement_ClientEmail' => ['align', 'bind', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientStatement_ClientInfo' => ['align', 'bind', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'lineHeight', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientStatement_ClientName' => ['align', 'bind', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientStatement_ClientPhone' => ['align', 'bind', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientStatement_StatementDate' => ['align', 'bind', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ClientStatement_TransactionsTable' => ['bind', 'currencySymbol', 'dataFill', 'dataFillColor', 'dataFillColor2', 'dataFontColor', 'dataFontFamily', 'dataFontSize', 'headerFill', 'headerFillColor', 'headerFontColor', 'headerFontFamily', 'headerFontSize', 'headerFontStyle', 'height', 'id', 'showBorders', 'type', 'width', 'x', 'y'],

        'ReceiptsReport_ItemsTable' => ['bind', 'borderColor', 'borderWidth', 'currencySymbol', 'dataFillColor2', 'dataFontColor', 'dataFontFamily', 'dataFontSize', 'dataFontStyle', 'headerFill', 'headerFillColor', 'headerFontColor', 'headerFontFamily', 'headerFontSize', 'headerFontStyle', 'height', 'id', 'labelDate', 'labelDirection', 'labelLinked', 'labelTotal', 'labelVat', 'labelVendor', 'lineHeight', 'showBorders', 'type', 'width', 'x', 'y'],
        'ReceiptsReport_Note' => ['align', 'bind', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'lineHeight', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ReceiptsReport_Period' => ['align', 'bind', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ReceiptsReport_Title' => ['align', 'bind', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'textColor', 'type', 'value', 'width', 'x', 'y'],
        'ReceiptsReport_TotalsTable' => ['bind', 'borderColor', 'borderWidth', 'currencySymbol', 'fontFamily', 'fontSize', 'fontStyle', 'height', 'id', 'labelCount', 'labelTotal', 'labelVatTotal', 'lineHeight', 'showBorders', 'textColor', 'type', 'width', 'x', 'y'],

        'Rect' => ['b', 'fillB', 'fillG', 'fillR', 'g', 'height', 'id', 'lineWidth', 'r', 'style', 'type', 'width', 'x', 'y'],
    ];
}

function ai_layout_field_type_map(): array {
    return [
        'id' => 'number', 'x' => 'number', 'y' => 'number', 'width' => 'number', 'height' => 'number',
        'x1' => 'number', 'y1' => 'number', 'x2' => 'number', 'y2' => 'number',
        'fontSize' => 'number', 'lineWidth' => 'number', 'lineHeight' => 'number', 'maxHeight' => 'number',
        'borderWidth' => 'number', 'currencyDecimals' => 'number',
        'r' => 'number', 'g' => 'number', 'b' => 'number',
        'textR' => 'number', 'textG' => 'number', 'textB' => 'number',
        'fillR' => 'number', 'fillG' => 'number', 'fillB' => 'number',
        'r_border' => 'number', 'g_border' => 'number', 'b_border' => 'number',
        'visible' => 'boolean', 'locked' => 'boolean', 'z' => 'number',
        'showBorders' => 'boolean', 'showVATColumn' => 'boolean', 'borderShow' => 'boolean',
        'dataHierarchy' => 'boolean', 'dataMulticolor' => 'boolean',
        'hideAcctType' => 'boolean', 'hideCode' => 'boolean', 'hideNoBalance' => 'boolean',
        'summaryOnly' => 'boolean', 'qtyForceInteger' => 'boolean',
        'headerFill' => 'boolean', 'fill' => 'boolean',
        'dataFill' => 'boolean|string',
        'border' => 'object', 'columns' => 'object', 'sections' => 'object', 'colors' => 'object',
        'headerStyle' => 'object', 'dataStyle' => 'object', 'colWidths' => 'object',
        'borderLeft' => 'boolean', 'borderTop' => 'boolean', 'borderRight' => 'boolean', 'borderBottom' => 'boolean',
        'borderL' => 'boolean', 'borderT' => 'boolean', 'borderR' => 'boolean', 'borderB' => 'boolean',
    ];
}

function ai_layout_field_enums(): array {
    return [
        'align'       => ['L', 'C', 'R'],
        'fontStyle'   => ['', 'B', 'I', 'U', 'BI'],
        'orientation' => ['P', 'L'],
        'imgType'     => ['', 'png', 'jpg', 'jpeg', 'gif'],
        'bind'        => ['none', 'header', 'items', 'totals', 'footer', 'data', 'body'],
        'dataFill'    => [false, true, 'stripe'],
    ];
}

function ai_layout_type_has_field(string $type, string $field): bool {
    static $base = ['z' => 1, 'visible' => 1, 'locked' => 1, 'id' => 1, 'type' => 1];
    if (isset($base[$field])) return true;
    $core = ai_layout_object_schema()[$type] ?? null;
    if ($core !== null) {
        return isset($core['fields'][$field]) || in_array($field, $core['required'] ?? [], true);
    }
    $ext = ai_layout_extended_type_fields();
    if (isset($ext[$type])) {
        return in_array($field, $ext[$type], true);
    }
    return true;
}

function ai_layout_valid_field_names(string $type): array {
    $base = ['id', 'type', 'z', 'visible', 'locked'];
    $core = ai_layout_object_schema()[$type] ?? null;
    if ($core !== null) {
        $names = array_unique(array_merge(array_keys($core['fields']), $core['required'] ?? [], $base));
        sort($names);
        return $names;
    }
    $ext = ai_layout_extended_type_fields();
    if (isset($ext[$type])) {
        $names = array_unique(array_merge($ext[$type], $base));
        sort($names);
        return $names;
    }
    sort($base);
    return $base;
}

function ai_layout_type_family(string $type): string {
    foreach (['ClientInvoice' => 'ClientInvoice_*', 'ClientProcess' => 'ClientProcess_*',
              'ClientRequest' => 'ClientRequest_*', 'ClientStatement' => 'ClientStatement_*',
              'ReceiptsReport' => 'ReceiptsReport_*'] as $p => $fam) {
        if (strpos($type, $p . '_') === 0) return $fam;
    }
    if ($type === 'Rect') return 'Rect';
    if (in_array($type, ['CFTable', 'TBTable', 'ISTable', 'BSTable', 'VRTable', 'BSRTable'], true)) return 'core table';
    return '';
}

function ai_validate_layout_object($el): array {
    if (!is_array($el)) {
        return ['valid' => false, 'errors' => ['element is not an object']];
    }
    $type = isset($el['type']) ? $el['type'] : null;
    if ($type === null || $type === '') {
        return ['valid' => false, 'errors' => ['missing type']];
    }
    $schema = ai_layout_object_schema()[$type] ?? null;
    if ($schema === null) {
        return ['valid' => true, 'errors' => []];
    }
    $errors = [];
    foreach ($schema['required'] as $r) {
        if (!array_key_exists($r, $el) || $el[$r] === null || $el[$r] === '') {
            $errors[] = 'missing required field: ' . $r;
        }
    }
    foreach ($schema['fields'] as $name => $t) {
        if (!array_key_exists($name, $el)) continue;
        $v = $el[$name];
        if ($v === null) continue;
        if ($t === 'boolean' && !is_bool($v)) {
            $errors[] = $name . ' should be boolean';
        } elseif ($t === 'number' && !is_int($v) && !is_float($v)) {
            $errors[] = $name . ' should be number';
        } elseif ($t === 'string' && !is_string($v)) {
            $errors[] = $name . ' should be string';
        } elseif ($t === 'object' && !is_array($v) && !is_bool($v)) {
            $errors[] = $name . ' should be object';
        }
    }
    return ['valid' => count($errors) === 0, 'errors' => $errors];
}

function ai_validate_layout($layout): array {
    $byType = [];
    if (!is_array($layout)) {
        return ['valid' => false, 'errors' => ['layout is not an object'], 'by_type' => $byType];
    }
    $errors = [];
    $type = isset($layout['type']) ? (string)$layout['type'] : '';
    if (!isset(ai_layout_doc_types()[$type])) {
        $errors[] = 'top-level type must be one of: ' . implode(', ', array_keys(ai_layout_doc_types()));
    }
    if (array_key_exists('pageWidth', $layout) && $layout['pageWidth'] !== null && !is_int($layout['pageWidth']) && !is_float($layout['pageWidth'])) {
        $errors[] = 'pageWidth should be number';
    }
    if (array_key_exists('pageHeight', $layout) && $layout['pageHeight'] !== null && !is_int($layout['pageHeight']) && !is_float($layout['pageHeight'])) {
        $errors[] = 'pageHeight should be number';
    }
    if (array_key_exists('orientation', $layout) && $layout['orientation'] !== null && !is_string($layout['orientation'])) {
        $errors[] = 'orientation should be string';
    }
    $els = $layout['elements'] ?? null;
    if (!is_array($els)) {
        $errors[] = 'elements must be an array';
    } else {
        foreach ($els as $i => $el) {
            $sub = ai_validate_layout_object($el);
            if (!$sub['valid']) {
                $elType = is_array($el) && !empty($el['type']) ? (string)$el['type'] : ('element ' . $i);
                foreach ($sub['errors'] as $e) {
                    $errors[] = $elType . ': ' . $e;
                }
            }
            if (is_array($el) && !empty($el['type'])) {
                $t = (string)$el['type'];
                $byType[$t] = ($byType[$t] ?? 0) + 1;
            }
        }
    }
    return ['valid' => count($errors) === 0, 'errors' => $errors, 'by_type' => $byType];
}


function ai_layout_sample_dialog_data(string $type): array {
    return [];
}

function ai_layout_safe_name(string $name): string {
    $s = preg_replace('/[^A-Za-z0-9_]/', '_', $name);
    $s = trim((string)$s, '_');
    if ($s === '' || strlen($s) > 64) {
        $s = $s === '' ? 'AI_Layout' : ('AI_' . substr(md5($name), 0, 12));
    }
    return $s;
}

function ai_layout_documents_dir(): string {
    if (!empty($GLOBALS['ai_layout_test_dir']) && is_dir($GLOBALS['ai_layout_test_dir'])) {
        return rtrim((string)$GLOBALS['ai_layout_test_dir'], '/');
    }
    return rtrim(PUBLIC_PATH, '/') . '/documents';
}

function ai_layout_render_pdf_path(): string {
    if (!empty($GLOBALS['ai_render_pdf_test_path']) && is_file($GLOBALS['ai_render_pdf_test_path'])) {
        return (string)$GLOBALS['ai_render_pdf_test_path'];
    }
    return PUBLIC_PATH . 'render_pdf.php';
}

function ai_layout_describe(array $layout, string $type): array {
    $label = ai_layout_doc_types()[$type] ?? $type;
    $els = is_array($layout['elements'] ?? null) ? $layout['elements'] : [];
    $n = count($els);
    $types = [];
    foreach ($els as $el) {
        if (is_array($el) && !empty($el['type'])) {
            $t = (string)$el['type'];
            $types[$t] = ($types[$t] ?? 0) + 1;
        }
    }
    $bits = [];
    foreach ($types as $t => $c) {
        $bits[] = $c . 'x ' . $t;
    }
    $desc = 'A ' . $label . ' layout with ' . $n . ' element(s)';
    if ($bits) {
        $desc .= ': ' . implode(', ', $bits);
    }
    return ['description' => $desc . '.', 'element_count' => $n, 'by_type' => $types];
}

function ai_layout_spec_prompt(?string $hintType, string $focus): string {
    $typeNote = $hintType !== null && $hintType !== ''
        ? "The user wants this to become a " . (ai_layout_doc_types()[$hintType] ?? $hintType) . " layout; detect whether the image matches."
        : "Detect which KWELIE document kind the image shows (invoice, quote/estimate, statement, bank statement, trial balance, income statement, balance sheet, cash flow, VAT report, receipts report, etc.).";
    return "You are a document-layout analyst for the KWELIE accounting system. Read the attached "
        . "image of a document and return ONLY a JSON object describing its STRUCTURE — do NOT design a "
        . "layout or emit layout elements. Shape:\n"
        . "{\n"
        . "  \"doc_type\": \"<best-guess KWELIE key: client_invoice|client_request|client_process|"
        . "client_statement|bankstatment|trialbalance|incomestatement|balancesheet|cashflow|vatreport|"
        . "receipts_report|unknown\",\n"
        . "  \"orientation\": \"P\"|\"L\",\n"
        . "  \"page_size_mm\": [width, height],\n"
        . "  \"regions\": [ { \"role\": \"logo|title|client_info|doc_number|date|line_items|totals|"
        . "note|footer|rule|other\", \"suggested_type\": \"Image|Text|Cell|Line|CFTable|TBTable|"
        . "ISTable|BSTable|VRTable\", \"text\": \"<visible text or empty>\", \"approx_position\": "
        . "\"<top-left|top-right|center|bottom-left|bottom-right|row N>\", \"fonts\": \"<family/size "
        . "if readable>\", \"colors\": \"<hex if readable>\" } ]\n"
        . "}\n"
        . "Keep regions coarse (one per visual block, ~6-15 total). approx_position is a hint, not a "
        . "coordinate. Return ONLY the JSON — no markdown fences, no commentary.\n"
        . $typeNote . ($focus !== '' ? "\nUser focus: " . $focus : "");
}


function ai_action_extract_layout_spec_from_image(PDO $pdo, array $args, int $userId, array $ctx = []): array {
    $image = $ctx['image'] ?? null;
    if (!$image || empty($image['abs_path']) || !is_file($image['abs_path'])) {
        return ['ok' => false, 'message' => 'No image is attached to your latest message. Attach a screenshot or photo of the document whose layout you want to base yours on, then ask again.'];
    }
    $hintType = null;
    if (isset($args['report_type']) && trim((string)$args['report_type']) !== '') {
        $hintType = ai_resolve_layout_doc_type((string)$args['report_type']);
        if ($hintType === null) {
            $accepted = [];
            foreach (ai_layout_doc_types() as $k => $lbl) { $accepted[] = $k . ' (' . $lbl . ')'; }
            return ['ok' => false, 'message' => 'Unknown report type "' . trim((string)$args['report_type']) . '". Expected one of: ' . implode(', ', $accepted) . '. Common spellings like income_statement, bank statement, invoice, quote, or vat are accepted.'];
        }
    }
    $focus = trim((string)($args['focus'] ?? ''));

    $imgBytes = @file_get_contents($image['abs_path']);
    if ($imgBytes === false) {
        return ['ok' => false, 'message' => 'Could not read the attached image file.'];
    }
    $imgB64 = base64_encode($imgBytes);
    $imgMime = (string)($image['mime'] ?? 'image/jpeg');

    $client = ai_make_client($pdo);
    $messages = [
        ['role' => 'system', 'content' => ai_layout_spec_prompt($hintType, $focus)],
        ['role' => 'user',
         'content' => 'Describe the structure of this document as the JSON spec — no markdown fences, no commentary.',
         'images' => [['b64' => $imgB64, 'mime' => $imgMime]]],
    ];
    $spec = null; $content = ''; $rawForError = ''; $lastErr = null;
    $visionTimeout = max(180, (int)ai_setting($pdo, 'timeout', 30));
    $visionPasses = [ ['response_format' => ['type' => 'json_object'], 'timeout' => $visionTimeout], ['timeout' => $visionTimeout] ];
    foreach ($visionPasses as $passOpts) {
        $resp = $client->chat($messages, [], $passOpts);
        $lastErr = $resp->getError();
        $content = trim((string)$resp->getContent());
        $rawForError = $content;
        if ($content !== '' && strpos($content, '```') !== false) {
            $content = preg_replace('/^\s*```(?:json)?\s*/i', '', $content);
            $content = preg_replace('/\s*```\s*$/i', '', $content);
            $content = trim($content);
        }
        if ($content !== '' && $content[0] !== '{') {
            $s = strpos($content, '{');
            $e = strrpos($content, '}');
            if ($s !== false && $e !== false && $e > $s) {
                $content = substr($content, $s, $e - $s + 1);
            }
        }
        $spec = json_decode($content, true);
        if (is_array($spec)) break;
        if ($lastErr !== null && $lastErr !== '') break;
    }
    if (!is_array($spec)) {
        if ($lastErr !== null && $lastErr !== '') {
            $isTimeout = stripos((string)$lastErr, 'timed out') !== false || stripos((string)$lastErr, 'timeout') !== false;
            $hint = $isTimeout
                ? ' The vision call allows up to ' . $visionTimeout . 's (longer than the 30s default); if it still times out, raise ai_timeout in Settings → AI Settings above ' . $visionTimeout . 's, warm the model with a short text turn first, or use a smaller/faster vision model.'
                : ' Vision is on, so the configured model must accept image input — check Settings → AI Settings that the model is vision-capable and the endpoint is reachable.';
            return ['ok' => false, 'message' => 'The vision call failed: ' . $lastErr . '.' . $hint, 'result' => ['raw' => substr($rawForError, 0, 500), 'last_options' => ['timeout' => $visionTimeout]]];
        }
        $raw = $rawForError !== '' ? $rawForError : '(empty response)';
        return ['ok' => false, 'message' => 'The vision model did not return a valid JSON spec (retried without JSON mode; still no valid JSON). It returned (first 800 chars): ' . PHP_EOL . substr($raw, 0, 800) . PHP_EOL . 'Try a clearer image, or a model that supports JSON output and vision.', 'result' => ['raw' => substr($raw, 0, 800)]];
    }
    $docType = isset($spec['doc_type']) ? trim((string)$spec['doc_type']) : 'unknown';
    $orientation = isset($spec['orientation']) ? strtoupper(trim((string)$spec['orientation'])) : 'P';
    if ($orientation !== 'L') $orientation = 'P';
    $pageSize = isset($spec['page_size_mm']) && is_array($spec['page_size_mm']) ? array_slice($spec['page_size_mm'], 0, 2) : [210, 297];
    $regions = isset($spec['regions']) && is_array($spec['regions']) ? array_slice($spec['regions'], 0, 30) : [];
    $resolvedType = ai_resolve_layout_doc_type($docType);
    $specOut = [
        'doc_type'      => $resolvedType ?? $docType,
        'doc_type_label' => $resolvedType !== null ? (ai_layout_doc_types()[$resolvedType] ?? $resolvedType) : $docType,
        'orientation'   => $orientation,
        'page_size_mm'  => $pageSize,
        'regions'       => array_values($regions),
    ];
    $n = count($specOut['regions']);
    return [
        'ok'      => true,
        'result'  => $specOut,
        'message' => 'Read the image as a structure spec (' . $n . ' region'
                   . ($n === 1 ? '' : 's') . '; doc type "' . $specOut['doc_type_label'] . '", '
                   . $orientation . ' orientation). Use it to INFORM create_blank_layout + add_layout_element / '
                   . 'set_layout_element_property — do NOT treat this as a finished layout. Ask the user how to '
                   . 'start (blank / scaffold / clone a Default), then build element by element.',
    ];
}

function ai_action_save_document_layout(PDO $pdo, array $args, int $userId): array {
    $layoutName = trim((string)($args['layout_name'] ?? ''));
    if ($layoutName === '') {
        return ['ok' => false, 'message' => 'A layout_name is required.'];
    }
    $layout = $args['layout_json'] ?? null;
    if (!is_array($layout)) {
        return ['ok' => false, 'message' => 'layout_json must be the layout object generated earlier (a JSON object).'];
    }
    $validation = ai_validate_layout($layout);
    if (!$validation['valid']) {
        return ['ok' => false, 'message' => 'The layout failed validation and was not saved: ' . implode('; ', array_slice($validation['errors'], 0, 8)) . '.', 'result' => ['validation' => $validation]];
    }
    $safe = ai_layout_safe_name($layoutName);
    $dir = ai_layout_documents_dir();
    if (!is_dir($dir)) {
        return ['ok' => false, 'message' => 'The documents directory does not exist.'];
    }
    $path = $dir . '/' . $safe . '.layout';
    if (strpos($safe, 'Default_') === 0 && is_file($path)) {
        return ['ok' => false, 'message' => 'Cannot overwrite a shipped default layout (' . $safe . '.layout). Choose a different name.'];
    }
    $bytes = @file_put_contents($path, json_encode($layout, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    if ($bytes === false) {
        return ['ok' => false, 'message' => 'Could not write the layout file (check the documents folder is writable).'];
    }
    return ['ok' => true, 'result' => ['filename' => $safe . '.layout', 'path' => $path, 'validation' => $validation], 'message' => 'Saved layout ' . $safe . '.layout — it now appears in the document editor\'s layout picker.'];
}


function ai_action_list_available_fonts(PDO $pdo, array $args, int $userId): array {
    $manifestPath = $GLOBALS['ai_font_manifest_test_path'] ?? (PRIVATE_PATH . 'fonts/font_manifest.json');
    $out = [];
    if (is_file($manifestPath)) {
        $data = json_decode((string)file_get_contents($manifestPath), true);
        if (is_array($data)) {
            foreach ($data as $f) {
                if (!is_array($f)) continue;
                $out[] = [
                    'name'   => (string)($f['name'] ?? ''),
                    'family' => (string)($f['family'] ?? $f['name'] ?? ''),
                ];
            }
        }
    }
    return ['ok' => true, 'result' => ['count' => count($out), 'fonts' => $out], 'message' => count($out) . ' font(s) available. Set an element\'s fontFamily to one of these names.'];
}

function ai_action_list_available_images(PDO $pdo, array $args, int $userId): array {
    $dir = getenv('DONNOTEC_IMAGES_DIR') ?: (rtrim(PUBLIC_PATH, '/') . '/documents/images');
    $out = [];
    if (is_dir($dir)) {
        foreach (scandir($dir) as $ent) {
            if ($ent === '.' || $ent === '..') continue;
            $ext = strtolower(pathinfo($ent, PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true)) {
                $out[] = $ent;
            }
        }
    }
    sort($out);
    return ['ok' => true, 'result' => ['count' => count($out), 'directory' => 'documents/images', 'images' => $out], 'message' => count($out) . ' image(s) available in documents/images. Set an Image element\'s `image` field to one of these bare filenames.'];
}

function ai_action_get_element_type_schema(PDO $pdo, array $args, int $userId): array {
    $type = trim((string)($args['element_type'] ?? ''));
    if ($type === '') {
        return ['ok' => false, 'message' => 'An element_type is required (e.g. "Text", "Cell", "ClientInvoice_InvoiceNumber", "TBTable").'];
    }
    $enums = ai_layout_field_enums();
    $typeMap = ai_layout_field_type_map();
    $core = ai_layout_object_schema()[$type] ?? null;
    if ($core !== null) {
        $fields = [];
        foreach ($core['fields'] as $name => $t) {
            $fields[$name] = ['type' => $t, 'required' => in_array($name, $core['required'] ?? [], true)];
            if (isset($enums[$name])) $fields[$name]['enum'] = $enums[$name];
        }
        return ['ok' => true, 'result' => [
            'catalogued' => true, 'element_type' => $type, 'family' => ai_layout_type_family($type),
            'required' => $core['required'], 'fields' => $fields,
        ], 'message' => 'Schema for ' . $type . ': ' . count($fields) . ' valid field(s). Only these field names may be set on a ' . $type . ' element.'];
    }
    $ext = ai_layout_extended_type_fields();
    if (isset($ext[$type])) {
        $fields = [];
        foreach ($ext[$type] as $name) {
            $fields[$name] = ['type' => $typeMap[$name] ?? 'string', 'required' => in_array($name, ['id', 'type'], true)];
            if (isset($enums[$name])) $fields[$name]['enum'] = $enums[$name];
        }
        return ['ok' => true, 'result' => [
            'catalogued' => true, 'element_type' => $type, 'family' => ai_layout_type_family($type),
            'required' => ['id', 'type'], 'fields' => $fields,
        ], 'message' => 'Schema for ' . $type . ': ' . count($fields) . ' valid field(s). Only these field names may be set on a ' . $type . ' element.'];
    }
    $fam = ai_layout_type_family($type);
    return ['ok' => true, 'result' => [
        'catalogued' => false, 'element_type' => $type, 'family' => $fam,
        'hint' => 'This element type is not in the schema catalog, so the tools will NOT refuse a property on it — but you should call get_document_layout and read the exact keys an existing ' . $type . ' element carries, then set only those. For known types, get_element_type_schema lists the valid properties.',
    ], 'message' => $type . ' is uncatalogued — use get_document_layout to see its real keys before setting properties.'];
}

function ai_action_create_blank_layout(PDO $pdo, array $args, int $userId): array {
    $reportType = ai_resolve_layout_doc_type((string)($args['report_type'] ?? ''));
    if ($reportType === null) {
        $accepted = [];
        foreach (ai_layout_doc_types() as $k => $lbl) { $accepted[] = $k . ' (' . $lbl . ')'; }
        return ['ok' => false, 'message' => 'Unknown report type "' . trim((string)($args['report_type'] ?? '')) . '". Expected one of: ' . implode(', ', $accepted) . '. Common spellings like income_statement, bank statement, invoice, quote, or vat are accepted.'];
    }
    $layoutName = trim((string)($args['layout_name'] ?? ''));
    if ($layoutName === '') {
        return ['ok' => false, 'message' => 'A layout_name is required (the name the new blank layout will be saved under).'];
    }
    $safe = ai_layout_safe_name($layoutName);
    if (strpos($safe, 'Default_') === 0) {
        return ['ok' => false, 'message' => 'Cannot create a layout named "' . $safe . '" — names starting with "Default_" are reserved for shipped default layouts. Choose a different name.'];
    }
    $dir = ai_layout_documents_dir();
    if (!is_dir($dir)) {
        return ['ok' => false, 'message' => 'The documents directory does not exist.'];
    }
    $path = $dir . '/' . $safe . '.layout';
    $layout = [
        'type'        => $reportType,
        'pageWidth'   => 210,
        'pageHeight'  => 297,
        'orientation' => 'P',
        'elements'    => [],
        'dialogData'  => [],
    ];
    $wb = ai_layout_write_back($path, $layout);
    if (!$wb['ok']) return $wb;
    $prev = ai_layout_preview($layout, $reportType, $safe);
    return ['ok' => true, 'result' => ['filename' => $safe . '.layout', 'report_type' => $reportType, 'element_count' => 0, 'validation' => $wb['validation'], 'preview_url' => $prev['url']], 'preview' => "[\xF0\x9F\x91\x81 Preview PDF](" . $prev['url'] . ")", 'message' => 'Created a blank ' . (ai_layout_doc_types()[$reportType] ?? $reportType) . ' layout saved as "' . $safe . '.layout" (0 elements). Ask the user how to proceed, then add elements with add_layout_element. Offer the live editor link: document_editor.php?layout=' . $safe . '&ai=1'];
}


function ai_layout_next_id(array $layout): int {
    $max = 0;
    foreach (($layout['elements'] ?? []) as $el) {
        if (is_array($el) && isset($el['id']) && (int)$el['id'] > $max) {
            $max = (int)$el['id'];
        }
    }
    return $max + 1;
}

function ai_layout_find_index(array $layout, int $id): ?int {
    foreach (($layout['elements'] ?? []) as $i => $el) {
        if (is_array($el) && isset($el['id']) && (int)$el['id'] === $id) {
            return $i;
        }
    }
    return null;
}

function ai_layout_load_for_edit(string $name): array {
    $safe = ai_layout_safe_name($name);
    $dir = ai_layout_documents_dir();
    if (!is_dir($dir)) {
        return ['ok' => false, 'message' => 'The documents directory does not exist.'];
    }
    $path = $dir . '/' . $safe . '.layout';
    if (!is_file($path)) {
        return ['ok' => false, 'message' => 'No layout named "' . $safe . '.layout" exists. Use list_document_layouts to see the available layouts.'];
    }
    if (strpos($safe, 'Default_') === 0) {
        return ['ok' => false, 'message' => 'Cannot edit a shipped default layout (' . $safe . '.layout) in place. To modify it, first create a new blank layout with create_blank_layout, then copy the elements you want from this Default with copy_layout_elements, and edit the copy.'];
    }
    $layout = json_decode((string)@file_get_contents($path), true);
    if (!is_array($layout)) {
        return ['ok' => false, 'message' => 'The layout file "' . $safe . '.layout" is not valid JSON.'];
    }
    $type = isset($layout['type']) ? (string)$layout['type'] : '';
    if (!isset(ai_layout_doc_types()[$type])) {
        return ['ok' => false, 'message' => 'The layout file "' . $safe . '.layout" has an unknown document type ("' . $type . '").'];
    }
    if (!isset($layout['elements']) || !is_array($layout['elements'])) {
        $layout['elements'] = [];
    }
    return ['ok' => true, 'layout' => $layout, 'path' => $path, 'safe' => $safe];
}

function ai_layout_write_back(string $path, array $layout): array {
    $validation = ai_validate_layout($layout);
    if (!$validation['valid']) {
        return ['ok' => false, 'validation' => $validation, 'message' => 'The edited layout failed validation and was not saved: ' . implode('; ', array_slice($validation['errors'], 0, 8)) . '.'];
    }
    $bytes = @file_put_contents($path, json_encode($layout, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    if ($bytes === false) {
        return ['ok' => false, 'validation' => $validation, 'message' => 'Could not write the layout file (check the documents folder is writable).'];
    }
    return ['ok' => true, 'validation' => $validation];
}

function ai_layout_preview(array $layout, string $type, string $safeName): array {
    $token = ai_token_encode([
        'rt'  => $type,
        'ly'  => $layout,
        'fn'  => $safeName . '.pdf',
        'exp' => time() + 7200,
    ]);
    return ['token' => $token, 'url' => 'ai_chat.php?ajax=download_layout_preview&t=' . $token];
}


function ai_action_list_document_layouts(PDO $pdo, array $args, int $userId): array {
    $dir = ai_layout_documents_dir();
    if (!is_dir($dir)) {
        return ['ok' => false, 'message' => 'The documents directory does not exist.'];
    }
    $rows = [];
    foreach (scandir($dir) as $f) {
        if (substr($f, -7) !== '.layout' || $f[0] === '.' || !is_file($dir . '/' . $f)) continue;
        $layout = json_decode((string)@file_get_contents($dir . '/' . $f), true);
        $type = is_array($layout) && isset($layout['type']) ? (string)$layout['type'] : '';
        $n = (is_array($layout) && isset($layout['elements']) && is_array($layout['elements'])) ? count($layout['elements']) : 0;
        $rows[] = ['filename' => $f, 'type' => $type, 'element_count' => $n];
    }
    usort($rows, static function ($a, $b) { return strcmp($a['filename'], $b['filename']); });
    return ['ok' => true, 'result' => ['layouts' => $rows, 'count' => count($rows)], 'message' => count($rows) . ' layout(s) in the documents folder.'];
}

function ai_action_get_document_layout(PDO $pdo, array $args, int $userId): array {
    $name = trim((string)($args['layout_name'] ?? ''));
    if ($name === '') {
        return ['ok' => false, 'message' => 'A layout_name is required.'];
    }
    $safe = ai_layout_safe_name($name);
    $dir = ai_layout_documents_dir();
    $path = $dir . '/' . $safe . '.layout';
    if (!is_file($path)) {
        return ['ok' => false, 'message' => 'No layout named "' . $safe . '.layout" exists. Use list_document_layouts to see the available layouts.'];
    }
    $layout = json_decode((string)@file_get_contents($path), true);
    if (!is_array($layout)) {
        return ['ok' => false, 'message' => 'The layout file "' . $safe . '.layout" is not valid JSON.'];
    }
    $type = isset($layout['type']) ? (string)$layout['type'] : '';
    $desc = ai_layout_describe($layout, $type !== '' ? $type : 'unknown');
    return ['ok' => true, 'result' => ['layout' => $layout, 'filename' => $safe . '.layout', 'description' => $desc['description'], 'element_count' => $desc['element_count'], 'by_type' => $desc['by_type']], 'message' => $desc['description']];
}


function ai_action_move_layout_element(PDO $pdo, array $args, int $userId): array {
    $name = trim((string)($args['layout_name'] ?? ''));
    $id = (int)($args['element_id'] ?? 0);
    $dx = (float)($args['dx'] ?? 0);
    $dy = (float)($args['dy'] ?? 0);
    $load = ai_layout_load_for_edit($name);
    if (!$load['ok']) return $load;
    $layout = $load['layout']; $path = $load['path']; $safe = $load['safe'];
    $i = ai_layout_find_index($layout, $id);
    if ($i === null) {
        return ['ok' => false, 'message' => 'No element with id ' . $id . ' in "' . $safe . '.layout". Use get_document_layout to list element ids.'];
    }
    $el = &$layout['elements'][$i];
    if ((string)($el['type'] ?? '') === 'Line') {
        $el['x1'] = (float)($el['x1'] ?? 0) + $dx; $el['x2'] = (float)($el['x2'] ?? 0) + $dx;
        $el['y1'] = (float)($el['y1'] ?? 0) + $dy; $el['y2'] = (float)($el['y2'] ?? 0) + $dy;
    } else {
        $el['x'] = (float)($el['x'] ?? 0) + $dx;
        $el['y'] = (float)($el['y'] ?? 0) + $dy;
    }
    unset($el);
    $wb = ai_layout_write_back($path, $layout);
    if (!$wb['ok']) return $wb;
    $prev = ai_layout_preview($layout, (string)$layout['type'], $safe);
    return ['ok' => true, 'result' => ['filename' => $safe . '.layout', 'element_id' => $id, 'dx' => $dx, 'dy' => $dy, 'validation' => $wb['validation'], 'preview_url' => $prev['url']], 'preview' => "[\xF0\x9F\x91\x81 Preview PDF](" . $prev['url'] . ")", 'message' => 'Moved element #' . $id . ' by (dx=' . $dx . ', dy=' . $dy . ') mm in "' . $safe . '.layout" and saved.'];
}

function ai_action_resize_layout_element(PDO $pdo, array $args, int $userId): array {
    $name = trim((string)($args['layout_name'] ?? ''));
    $id = (int)($args['element_id'] ?? 0);
    $w = array_key_exists('width', $args) ? (float)$args['width'] : null;
    $h = array_key_exists('height', $args) ? (float)$args['height'] : null;
    $load = ai_layout_load_for_edit($name);
    if (!$load['ok']) return $load;
    $layout = $load['layout']; $path = $load['path']; $safe = $load['safe'];
    $i = ai_layout_find_index($layout, $id);
    if ($i === null) {
        return ['ok' => false, 'message' => 'No element with id ' . $id . ' in "' . $safe . '.layout". Use get_document_layout to list element ids.'];
    }
    $type = (string)($layout['elements'][$i]['type'] ?? '');
    if ($type === 'Line') {
        return ['ok' => false, 'message' => 'Line elements use x1/y1/x2/y2 (not width/height). Use set_layout_element_property to change a Line\'s endpoints, or move_layout_element to shift it.'];
    }
    if ($type === 'Text') {
        return ['ok' => false, 'message' => 'Text elements auto-size (no width/height). Use set_layout_element_property to change fontSize or value, or move_layout_element to reposition.'];
    }
    $newW = $w !== null ? max(1.0, $w) : null;
    $newH = $h !== null ? max(1.0, $h) : null;
    if ($newW !== null) $layout['elements'][$i]['width'] = $newW;
    if ($newH !== null) $layout['elements'][$i]['height'] = $newH;
    $wb = ai_layout_write_back($path, $layout);
    if (!$wb['ok']) return $wb;
    $prev = ai_layout_preview($layout, (string)$layout['type'], $safe);
    return ['ok' => true, 'result' => ['filename' => $safe . '.layout', 'element_id' => $id, 'width' => $newW, 'height' => $newH, 'validation' => $wb['validation'], 'preview_url' => $prev['url']], 'preview' => "[\xF0\x9F\x91\x81 Preview PDF](" . $prev['url'] . ")", 'message' => 'Resized element #' . $id . ' in "' . $safe . '.layout" and saved.'];
}

function ai_action_set_layout_element_property(PDO $pdo, array $args, int $userId): array {
    $name = trim((string)($args['layout_name'] ?? ''));
    $id = (int)($args['element_id'] ?? 0);
    $prop = trim((string)($args['property'] ?? ''));
    $value = array_key_exists('value', $args) ? $args['value'] : null;
    if ($prop === '') {
        return ['ok' => false, 'message' => 'A property name is required.'];
    }
    if ($prop === 'id' || $prop === 'type') {
        return ['ok' => false, 'message' => 'Cannot change the "' . $prop . '" property (it is the element identity). Use delete_layout_element + add_layout_element to replace an element.'];
    }
    $load = ai_layout_load_for_edit($name);
    if (!$load['ok']) return $load;
    $layout = $load['layout']; $path = $load['path']; $safe = $load['safe'];
    $i = ai_layout_find_index($layout, $id);
    if ($i === null) {
        return ['ok' => false, 'message' => 'No element with id ' . $id . ' in "' . $safe . '.layout". Use get_document_layout to list element ids.'];
    }
    $elType = (string)($layout['elements'][$i]['type'] ?? '');
    if ($elType !== '' && !ai_layout_type_has_field($elType, $prop)
        && !array_key_exists($prop, $layout['elements'][$i])) {
        $valid = ai_layout_valid_field_names($elType);
        return ['ok' => false,
            'message' => 'Property "' . $prop . '" does not exist on a "' . $elType . '" element. '
                . 'Valid properties: ' . implode(', ', $valid) . '. '
                . 'Call get_element_type_schema (element_type="' . $elType . '") to see the allowed options. '
                . 'If you want to remove a property, set value to null.',
            'result' => ['element_type' => $elType, 'property' => $prop, 'valid_properties' => $valid]];
    }
    if ($value === null) {
        unset($layout['elements'][$i][$prop]);
    } else {
        $layout['elements'][$i][$prop] = $value;
    }
    $elValid = ai_validate_layout_object($layout['elements'][$i]);
    if (!$elValid['valid']) {
        return ['ok' => false, 'message' => 'Setting "' . $prop . '" broke element #' . $id . ': ' . implode('; ', $elValid['errors']) . '. Not saved.', 'result' => ['element_validation' => $elValid]];
    }
    $wb = ai_layout_write_back($path, $layout);
    if (!$wb['ok']) return $wb;
    $prev = ai_layout_preview($layout, (string)$layout['type'], $safe);
    $valDesc = is_array($value) ? 'an ' . (array_is_list($value) ? 'array' : 'object') : (is_bool($value) ? ($value ? 'true' : 'false') : (is_scalar($value) ? (string)$value : 'a value'));
    return ['ok' => true, 'result' => ['filename' => $safe . '.layout', 'element_id' => $id, 'property' => $prop, 'value' => $value, 'validation' => $wb['validation'], 'preview_url' => $prev['url']], 'preview' => "[\xF0\x9F\x91\x81 Preview PDF](" . $prev['url'] . ")", 'message' => 'Set "' . $prop . '" = ' . $valDesc . ' on element #' . $id . ' in "' . $safe . '.layout" and saved.'];
}

function ai_action_add_layout_element(PDO $pdo, array $args, int $userId): array {
    $name = trim((string)($args['layout_name'] ?? ''));
    $el = $args['element'] ?? null;
    if (!is_array($el)) {
        return ['ok' => false, 'message' => 'An element object is required (the element to add, with a type and its fields).'];
    }
    $load = ai_layout_load_for_edit($name);
    if (!$load['ok']) return $load;
    $layout = $load['layout']; $path = $load['path']; $safe = $load['safe'];
    $newId = ai_layout_next_id($layout);
    $el['id'] = $newId;
    $elType = (string)($el['type'] ?? '');
    if ($elType !== '' && (isset(ai_layout_object_schema()[$elType]) || isset(ai_layout_extended_type_fields()[$elType]))) {
        $valid = ai_layout_valid_field_names($elType);
        $bad = [];
        foreach (array_keys($el) as $k) {
            if (in_array($k, ['id', 'type', 'z', 'visible', 'locked'], true)) continue;
            if (!ai_layout_type_has_field($elType, $k)) $bad[] = $k;
        }
        if ($bad) {
            return ['ok' => false,
                'message' => 'The new "' . $elType . '" element has field(s) that do not exist on that type: '
                    . implode(', ', $bad) . '. Valid fields: ' . implode(', ', $valid) . '. '
                    . 'Call get_element_type_schema (element_type="' . $elType . '") for the allowed options, then retry.',
                'result' => ['element_type' => $elType, 'invalid_fields' => $bad, 'valid_fields' => $valid]];
        }
    }
    $elValid = ai_validate_layout_object($el);
    if (!$elValid['valid']) {
        return ['ok' => false, 'message' => 'The new element is invalid: ' . implode('; ', $elValid['errors']) . '. Not added.', 'result' => ['element_validation' => $elValid]];
    }
    $layout['elements'][] = $el;
    $wb = ai_layout_write_back($path, $layout);
    if (!$wb['ok']) return $wb;
    $prev = ai_layout_preview($layout, (string)$layout['type'], $safe);
    return ['ok' => true, 'result' => ['filename' => $safe . '.layout', 'element_id' => $newId, 'element' => $el, 'validation' => $wb['validation'], 'preview_url' => $prev['url']], 'preview' => "[\xF0\x9F\x91\x81 Preview PDF](" . $prev['url'] . ")", 'message' => 'Added a new ' . (string)($el['type'] ?? 'element') . ' (id #' . $newId . ') to "' . $safe . '.layout" and saved.'];
}

function ai_action_delete_layout_element(PDO $pdo, array $args, int $userId): array {
    $name = trim((string)($args['layout_name'] ?? ''));
    $id = (int)($args['element_id'] ?? 0);
    $load = ai_layout_load_for_edit($name);
    if (!$load['ok']) return $load;
    $layout = $load['layout']; $path = $load['path']; $safe = $load['safe'];
    $i = ai_layout_find_index($layout, $id);
    if ($i === null) {
        return ['ok' => false, 'message' => 'No element with id ' . $id . ' in "' . $safe . '.layout". Use get_document_layout to list element ids.'];
    }
    array_splice($layout['elements'], $i, 1);
    $wb = ai_layout_write_back($path, $layout);
    if (!$wb['ok']) return $wb;
    $prev = ai_layout_preview($layout, (string)$layout['type'], $safe);
    return ['ok' => true, 'result' => ['filename' => $safe . '.layout', 'element_id' => $id, 'validation' => $wb['validation'], 'preview_url' => $prev['url']], 'preview' => "[\xF0\x9F\x91\x81 Preview PDF](" . $prev['url'] . ")", 'message' => 'Deleted element #' . $id . ' from "' . $safe . '.layout" and saved.'];
}

function ai_action_copy_layout_elements(PDO $pdo, array $args, int $userId): array {
    $srcName = trim((string)($args['source_layout_name'] ?? ''));
    $ids = $args['element_ids'] ?? [];
    $tgtName = trim((string)($args['target_layout_name'] ?? ''));
    $dx = (float)($args['dx'] ?? 0);
    $dy = (float)($args['dy'] ?? 0);
    if ($srcName === '' || $tgtName === '') {
        return ['ok' => false, 'message' => 'source_layout_name and target_layout_name are required.'];
    }
    if (!is_array($ids) || count($ids) === 0) {
        return ['ok' => false, 'message' => 'element_ids must be a non-empty list of element ids.'];
    }
    $srcSafe = ai_layout_safe_name($srcName);
    $dir = ai_layout_documents_dir();
    $srcPath = $dir . '/' . $srcSafe . '.layout';
    if (!is_file($srcPath)) {
        return ['ok' => false, 'message' => 'No source layout named "' . $srcSafe . '.layout" exists. Use list_document_layouts to see the available layouts.'];
    }
    $srcLayout = json_decode((string)@file_get_contents($srcPath), true);
    if (!is_array($srcLayout) || !isset($srcLayout['elements']) || !is_array($srcLayout['elements'])) {
        return ['ok' => false, 'message' => 'The source layout "' . $srcSafe . '.layout" is invalid or has no elements.'];
    }
    $clones = [];
    $missing = [];
    foreach ($ids as $want) {
        $want = (int)$want;
        $found = null;
        foreach ($srcLayout['elements'] as $el) {
            if (is_array($el) && isset($el['id']) && (int)$el['id'] === $want) { $found = $el; break; }
        }
        if ($found === null) { $missing[] = $want; continue; }
        $clones[] = $found;
    }
    if ($missing) {
        return ['ok' => false, 'message' => 'Element id(s) not found in "' . $srcSafe . '.layout": ' . implode(', ', $missing) . '. Use get_document_layout to list element ids.'];
    }
    $load = ai_layout_load_for_edit($tgtName);
    if (!$load['ok']) return $load;
    $tgtLayout = $load['layout']; $tgtPath = $load['path']; $tgtSafe = $load['safe'];
    $newIds = [];
    foreach ($clones as $clone) {
        $newId = ai_layout_next_id($tgtLayout);
        $clone['id'] = $newId;
        if ((string)($clone['type'] ?? '') === 'Line') {
            $clone['x1'] = (float)($clone['x1'] ?? 0) + $dx; $clone['x2'] = (float)($clone['x2'] ?? 0) + $dx;
            $clone['y1'] = (float)($clone['y1'] ?? 0) + $dy; $clone['y2'] = (float)($clone['y2'] ?? 0) + $dy;
        } else {
            if (array_key_exists('x', $clone)) $clone['x'] = (float)($clone['x'] ?? 0) + $dx;
            if (array_key_exists('y', $clone)) $clone['y'] = (float)($clone['y'] ?? 0) + $dy;
        }
        $tgtLayout['elements'][] = $clone;
        $newIds[] = $newId;
    }
    $wb = ai_layout_write_back($tgtPath, $tgtLayout);
    if (!$wb['ok']) return $wb;
    $prev = ai_layout_preview($tgtLayout, (string)$tgtLayout['type'], $tgtSafe);
    return ['ok' => true, 'result' => ['filename' => $tgtSafe . '.layout', 'source' => $srcSafe . '.layout', 'count' => count($newIds), 'new_element_ids' => $newIds, 'validation' => $wb['validation'], 'preview_url' => $prev['url']], 'preview' => "[\xF0\x9F\x91\x81 Preview PDF](" . $prev['url'] . ")", 'message' => 'Copied ' . count($newIds) . ' element(s) from "' . $srcSafe . '.layout" into "' . $tgtSafe . '.layout" (offset dx=' . $dx . ', dy=' . $dy . ') and saved. New element ids: ' . implode(', ', $newIds) . '.'];
}