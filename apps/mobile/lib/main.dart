// Flutter 3.50 keeps the stable Material widgets while the package split settles.
// ignore_for_file: deprecated_member_use
import 'dart:io';
import 'dart:convert';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';

import 'api/profitlens_api_client.dart';

void main() {
  runApp(const ProfitLensApp());
}

class ProfitLensApp extends StatelessWidget {
  const ProfitLensApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'ProfitLens',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        brightness: Brightness.dark,
        colorScheme: ColorScheme.fromSeed(
          seedColor: const Color(0xFF83CDBE),
          brightness: Brightness.dark,
          surface: const Color(0xFF111E2F),
        ),
        scaffoldBackgroundColor: const Color(0xFF0B1220),
        useMaterial3: true,
      ),
      home: const ProfitLensOnboardingPage(),
    );
  }
}

enum _OnboardingStage { account, workspace, business, documents }

class ProfitLensOnboardingPage extends StatefulWidget {
  const ProfitLensOnboardingPage({super.key});

  @override
  State<ProfitLensOnboardingPage> createState() => _ProfitLensOnboardingPageState();
}

class _ProfitLensOnboardingPageState extends State<ProfitLensOnboardingPage> {
  final ProfitLensApiClient _api = ProfitLensApiClient();
  final _email = TextEditingController();
  final _displayName = TextEditingController();
  final _password = TextEditingController();
  final _workspaceName = TextEditingController(text: 'My Business Workspace');
  final _businessCode = TextEditingController(text: 'MAIN');
  final _businessName = TextEditingController();
  final _timezone = TextEditingController(text: 'Asia/Kolkata');
  final _supplierCode = TextEditingController();
  final _supplierName = TextEditingController();
  final _customerCode = TextEditingController();
  final _customerName = TextEditingController();
  final _unitCode = TextEditingController(text: 'EA');
  final _unitName = TextEditingController(text: 'Each');
  final _productSku = TextEditingController();
  final _productName = TextEditingController();
  final _quotedPrice = TextEditingController();
  final _aliasName = TextEditingController();
  final _conversionFactor = TextEditingController();
  final _priceSourceRow = TextEditingController();
  final _priceQuantity = TextEditingController(text: '1');
  final _discountPerUnit = TextEditingController(text: '0');
  final _f10Question = TextEditingController(text: 'What were my total expenses?');

  _OnboardingStage _stage = _OnboardingStage.account;
  bool _registerMode = false;
  bool _busy = false;
  String _currency = 'INR';
  String _unitDimension = 'COUNT';
  String? _selectedProductId;
  String? _productUnitId;
  String? _priceUnitId;
  String? _conversionFromUnitId;
  String? _conversionToUnitId;
  String? _priceSupplierId;
  String? _priceSourceFileId;
  bool _taxInclusive = true;
  String? _userName;
  String? _workspaceId;
  String? _workspaceLabel;
  String? _businessId;
  String? _businessLabel;
  String? _selectedFilePath;
  String? _selectedFileName;
  String? _error;
  String? _notice;
  List<Map<String, dynamic>> _workspaces = [];
  List<Map<String, dynamic>> _businesses = [];
  List<Map<String, dynamic>> _files = [];
  List<Map<String, dynamic>> _suppliers = [];
  List<Map<String, dynamic>> _customers = [];
  List<Map<String, dynamic>> _units = [];
  List<Map<String, dynamic>> _products = [];
  Map<String, dynamic>? _priceHistory;
  Map<String, dynamic>? _f10Result;
  late Future<String> _apiStatus;

  @override
  void initState() {
    super.initState();
    _apiStatus = _checkApi();
  }

  Future<String> _checkApi() async {
    try {
      final response = await _api.health();
      return 'Connected to ${response['service'] ?? 'ProfitLens API'}.';
    } on ProfitLensApiException catch (error) {
      return error.message;
    } catch (_) {
      return 'API is not reachable. Start the local Docker stack and retry.';
    }
  }

  Future<void> _run(Future<void> Function() action) async {
    setState(() {
      _busy = true;
      _error = null;
      _notice = null;
    });
    try {
      await action();
    } catch (error) {
      if (mounted) {
        setState(() {
          _error = error is ProfitLensApiException
              ? error.message
              : 'Something went wrong. Please retry.';
        });
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _submitAccount() async {
    await _run(() async {
      if (_registerMode) {
        await _api.register(
          email: _email.text.trim(),
          displayName: _displayName.text.trim(),
          password: _password.text,
        );
      }
      final profile = await _api.login(
        email: _email.text.trim(),
        password: _password.text,
      );
      _userName = profile['display_name'] as String? ?? 'Business owner';
      _workspaces = (await _api.workspaces()).whereType<Map<String, dynamic>>().toList();
      if (_workspaces.isEmpty) {
        setState(() => _stage = _OnboardingStage.workspace);
      } else {
        await _activateWorkspace(_workspaces.first);
      }
    });
  }

  Future<void> _activateWorkspace(Map<String, dynamic> workspace) async {
    final id = workspace['workspace_id'] as String;
    await _api.selectWorkspace(id);
    setState(() {
      _workspaceId = id;
      _workspaceLabel = workspace['name'] as String? ?? 'Workspace';
      _currency = workspace['base_currency'] as String? ?? 'INR';
      _files = [];
      _businesses = [];
      _businessId = null;
      _businessLabel = null;
      _suppliers = [];
      _customers = [];
      _units = [];
      _products = [];
      _selectedProductId = null;
      _productUnitId = null;
      _priceUnitId = null;
      _conversionFromUnitId = null;
      _conversionToUnitId = null;
      _priceSupplierId = null;
      _priceSourceFileId = null;
      _priceSourceRow.clear();
      _priceHistory = null;
    });
    _businesses = (await _api.businesses()).whereType<Map<String, dynamic>>().toList();
    _files = (await _api.files()).whereType<Map<String, dynamic>>().toList();
    if (_businesses.isEmpty) {
      setState(() => _stage = _OnboardingStage.business);
    } else {
      _selectBusiness(_businesses.first);
      setState(() => _stage = _OnboardingStage.documents);
      await _loadParties(_businessId!);
      await _loadCatalogue(_businessId!);
    }
  }

  void _selectBusiness(Map<String, dynamic> business) {
    setState(() {
      _businessId = business['id'] as String;
      _businessLabel = business['legal_name'] as String? ?? 'Business';
      _suppliers = [];
      _customers = [];
      _units = [];
      _products = [];
      _priceHistory = null;
      _selectedProductId = null;
      _productUnitId = null;
      _priceSupplierId = null;
      _priceSourceFileId = null;
      _priceSourceRow.clear();
      _quotedPrice.clear();
      _priceQuantity.text = '1';
      _discountPerUnit.text = '0';
      _aliasName.clear();
      _conversionFactor.clear();
    });
  }

  Future<void> _loadParties(String businessId) async {
    final suppliers = (await _api.suppliers(businessId)).whereType<Map<String, dynamic>>().toList();
    final customers = (await _api.customers(businessId)).whereType<Map<String, dynamic>>().toList();
    if (mounted) {
      setState(() {
        _suppliers = suppliers;
        _customers = customers;
      });
    }
  }

  Future<void> _loadCatalogue(String businessId) async {
    final units = (await _api.units()).whereType<Map<String, dynamic>>().toList();
    final products = (await _api.products(businessId)).whereType<Map<String, dynamic>>().toList();
    if (!mounted) return;
    setState(() {
      _units = units;
      _products = products;
      _selectedProductId = products.isEmpty ? null : products.first['id'] as String;
      _productUnitId = units.isEmpty ? null : units.first['id'] as String;
      _priceUnitId = products.isEmpty ? (units.isEmpty ? null : units.first['id'] as String) : products.first['base_unit_id'] as String;
      _conversionFromUnitId = units.isEmpty ? null : units.first['id'] as String;
      _conversionToUnitId = products.isEmpty ? (units.isEmpty ? null : units.first['id'] as String) : products.first['base_unit_id'] as String;
      _priceSupplierId = _suppliers.isEmpty ? null : _suppliers.first['id'] as String;
      _priceHistory = null;
    });
    if (products.isNotEmpty) {
      final history = await _api.supplierPriceHistory(businessId, products.first['id'] as String);
      if (mounted) setState(() => _priceHistory = history);
    }
  }

  Future<void> _createUnit() async {
    await _run(() async {
      final created = await _api.createUnit(
        code: _unitCode.text.trim().toUpperCase(),
        displayName: _unitName.text.trim(),
        dimensionKey: _unitDimension,
      );
      setState(() {
        _units = [..._units, created];
        _productUnitId = created['id'] as String;
        _conversionFromUnitId = created['id'] as String;
        _unitCode.clear();
        _unitName.clear();
      });
    });
  }

  Future<void> _createProduct() async {
    if (_businessId == null || _productUnitId == null) return;
    await _run(() async {
      final created = await _api.createProduct(
        _businessId!,
        sku: _productSku.text.trim().isEmpty ? null : _productSku.text.trim().toUpperCase(),
        name: _productName.text.trim(),
        baseUnitId: _productUnitId!,
      );
      final product = {
        ...created,
        'base_unit_code': _units.firstWhere((unit) => unit['id'] == _productUnitId)['unit_code'],
      };
      setState(() {
        _products = [..._products, product];
        _selectedProductId = created['id'] as String;
        _priceUnitId = created['base_unit_id'] as String;
        _conversionToUnitId = created['base_unit_id'] as String;
        _productSku.clear();
        _productName.clear();
      });
      _priceHistory = await _api.supplierPriceHistory(_businessId!, created['id'] as String);
      if (mounted) setState(() {});
    });
  }

  Future<void> _selectProduct(String productId) async {
    if (_businessId == null) return;
    setState(() {
      _selectedProductId = productId;
      final product = _products.firstWhere((item) => item['id'] == productId);
      _priceUnitId = product['base_unit_id'] as String;
      _conversionToUnitId = product['base_unit_id'] as String;
      _priceHistory = null;
    });
    await _run(() async {
      final history = await _api.supplierPriceHistory(_businessId!, productId);
      if (mounted) setState(() => _priceHistory = history);
    });
  }

  Future<void> _createProductAlias() async {
    if (_businessId == null || _selectedProductId == null) return;
    await _run(() async {
      await _api.createProductAlias(_businessId!, _selectedProductId!, _aliasName.text.trim());
      _aliasName.clear();
      setState(() => _notice = 'Product alias saved for this business.');
    });
  }

  Future<void> _createUnitConversion() async {
    if (_businessId == null || _selectedProductId == null || _conversionFromUnitId == null || _conversionToUnitId == null) return;
    await _run(() async {
      await _api.createProductUnitConversion(
        _businessId!,
        _selectedProductId!,
        fromUnitId: _conversionFromUnitId!,
        toUnitId: _conversionToUnitId!,
        factor: _conversionFactor.text.trim(),
      );
      _conversionFactor.clear();
      _priceHistory = await _api.supplierPriceHistory(_businessId!, _selectedProductId!);
      if (mounted) setState(() => _notice = 'Unit conversion confirmed and saved. One source unit equals the factor of target units.');
    });
  }

  Future<void> _createSupplierPrice() async {
    if (_businessId == null || _selectedProductId == null || _priceSupplierId == null) return;
    final product = _products.firstWhere((item) => item['id'] == _selectedProductId);
    await _run(() async {
      await _api.createSupplierPrice(
        _businessId!,
        _selectedProductId!,
        supplierId: _priceSupplierId!,
        unitId: _priceUnitId ?? product['base_unit_id'] as String,
        quotedPrice: _quotedPrice.text.trim(),
        quantity: _priceQuantity.text.trim(),
        discountPerUnit: _discountPerUnit.text.trim(),
        currency: _currency,
        taxInclusive: _taxInclusive,
        sourceFileId: _priceSourceFileId,
        sourceRowNumber: _priceSourceFileId == null ? null : int.tryParse(_priceSourceRow.text.trim()),
      );
      _quotedPrice.clear();
      _priceQuantity.text = '1';
      _discountPerUnit.text = '0';
      _priceSourceFileId = null;
      _priceSourceRow.clear();
      _priceHistory = await _api.supplierPriceHistory(_businessId!, _selectedProductId!);
      if (mounted) setState(() {});
    });
  }

  Future<void> _createSupplier() async {
    if (_businessId == null) return;
    await _run(() async {
      final created = await _api.createSupplier(
        _businessId!,
        code: _supplierCode.text.trim().toUpperCase(),
        displayName: _supplierName.text.trim(),
      );
      setState(() {
        _suppliers = [..._suppliers, created];
        _priceSupplierId ??= created['id'] as String;
        _supplierCode.clear();
        _supplierName.clear();
      });
    });
  }

  Future<void> _createCustomer() async {
    if (_businessId == null) return;
    await _run(() async {
      final created = await _api.createCustomer(
        _businessId!,
        code: _customerCode.text.trim().toUpperCase(),
        displayName: _customerName.text.trim(),
      );
      setState(() {
        _customers = [..._customers, created];
        _customerCode.clear();
        _customerName.clear();
      });
    });
  }

  Future<void> _createWorkspace() async {
    await _run(() async {
      final created = await _api.createWorkspace(
        name: _workspaceName.text.trim(),
        baseCurrency: _currency,
      );
      await _activateWorkspace(created);
    });
  }

  Future<void> _createBusiness() async {
    await _run(() async {
      final created = await _api.createBusiness(
        businessCode: _businessCode.text.trim().toUpperCase(),
        legalName: _businessName.text.trim(),
        timezoneName: _timezone.text.trim(),
      );
      _businesses = [created];
      _selectBusiness(created);
      setState(() {
        _stage = _OnboardingStage.documents;
        _notice = 'Business profile created. You can now upload source documents.';
      });
      await _loadParties(created['id'] as String);
      await _loadCatalogue(created['id'] as String);
    });
  }


  Future<void> _askDecisionAssistant() async {
    final businessId = _businessId;
    if (businessId == null || _f10Question.text.trim().length < 3) return;
    await _run(() async {
      final today = DateTime.now();
      final from = today.subtract(const Duration(days: 29));
      final result = await _api.askDecisionAssistant(
        businessId,
        question: _f10Question.text.trim(),
        from: '${from.year.toString().padLeft(4, '0')}-${from.month.toString().padLeft(2, '0')}-${from.day.toString().padLeft(2, '0')}',
        to: '${today.year.toString().padLeft(4, '0')}-${today.month.toString().padLeft(2, '0')}-${today.day.toString().padLeft(2, '0')}',
      );
      if (mounted) {
        setState(() {
          _f10Result = result;
          _notice = 'F10 question processed. Usage: ${(result['usage'] as Map<String, dynamic>)['used']}/${(result['usage'] as Map<String, dynamic>)['limit']}.';
        });
      }
    });
  }

  Future<void> _f10Feedback(String messageId, String rating) async {
    final businessId = _businessId;
    if (businessId == null) return;
    await _run(() async {
      await _api.decisionAssistantFeedback(businessId, messageId, rating);
      if (mounted) setState(() => _notice = 'F10 feedback saved.');
    });
  }

  Future<void> _f10ProposalDecision(String proposalId, String decision) async {
    final businessId = _businessId;
    if (businessId == null) return;
    await _run(() async {
      final result = await _api.decideAssistantProposal(businessId, proposalId, decision);
      if (mounted) setState(() => _notice = 'Owner decision ${result['status']} recorded. No business action was executed.');
    });
  }

  Future<void> _chooseFile() async {
    try {
      final picked = await FilePicker.pickFile(
        type: FileType.custom,
        allowedExtensions: ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'csv', 'xls', 'xlsx'],
      );
      if (picked == null) return;
      if (picked.path == null) {
        setState(() => _error = 'This file provider did not return a readable local file. Save the file on this device and retry.');
        return;
      }
      final localFile = File(picked.path!);
      final bytes = await localFile.length();
      if (bytes > 20 * 1024 * 1024) {
        setState(() => _error = 'The selected file is larger than the 20 MB upload limit.');
        return;
      }
      setState(() {
        _selectedFilePath = localFile.path;
        _selectedFileName = picked.name;
        _error = null;
        _notice = null;
      });
    } catch (_) {
      setState(() => _error = 'The file picker could not open this document. Please retry.');
    }
  }

  Future<void> _uploadFile() async {
    if (_selectedFilePath == null) return;
    await _run(() async {
      final result = await _api.uploadWorkspaceFile(
        File(_selectedFilePath!),
        businessId: _businessId,
      );
      final latestFiles = (await _api.files()).whereType<Map<String, dynamic>>().toList();
      setState(() {
        _files = latestFiles;
        _notice = '${result['file_name']} was securely stored. Tap Review bill in the source-file list to enter and verify its details.';
        _selectedFilePath = null;
        _selectedFileName = null;
      });
    });
  }

  Future<void> _reviewDocument(String fileId) async {
    final businessId = _businessId;
    if (businessId == null) return;
    await _run(() async {
      final intake = await _api.startDocumentIntake(businessId, fileId);
      final document = await _api.document(businessId, intake['id'] as String);
      final history = await _api.documentHistory(businessId, intake['id'] as String);
      if (!mounted) return;
      final type = TextEditingController(text: (document['document_type'] == 'UNKNOWN' ? 'PURCHASE_INVOICE' : document['document_type']) as String);
      final supplier = TextEditingController(text: document['supplier_name'] as String? ?? '');
      final invoice = TextEditingController(text: document['invoice_number'] as String? ?? '');
      final date = TextEditingController(text: document['invoice_date'] as String? ?? '');
      final currency = TextEditingController(text: document['currency'] as String? ?? 'INR');
      final subtotal = TextEditingController(text: document['subtotal']?.toString() ?? '');
      final discount = TextEditingController(text: document['discount_total']?.toString() ?? '0.00');
      final tax = TextEditingController(text: document['tax_total']?.toString() ?? '');
      final total = TextEditingController(text: document['grand_total']?.toString() ?? '');
      final lines = TextEditingController(text: const JsonEncoder.withIndent('  ').convert(document['line_items'] ?? []));
      final reason = TextEditingController();
      try {
        final action = await showDialog<String>(
          context: context,
          builder: (dialogContext) => AlertDialog(
            title: Text('Review bill · ${document['source_format']}'),
            content: SizedBox(
              width: double.maxFinite,
              child: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Text('Extraction provider is not configured. Verify and enter every value from the original bill. Nothing is automatically posted.'),
                    const SizedBox(height: 12),
                    TextField(controller: type, decoration: const InputDecoration(labelText: 'Type: PURCHASE_INVOICE / SALES_INVOICE / EXPENSE_RECEIPT / OTHER')),
                    TextField(controller: supplier, decoration: const InputDecoration(labelText: 'Supplier / issuer')),
                    TextField(controller: invoice, decoration: const InputDecoration(labelText: 'Invoice number')),
                    TextField(controller: date, decoration: const InputDecoration(labelText: 'Invoice date (YYYY-MM-DD)')),
                    TextField(controller: currency, decoration: const InputDecoration(labelText: 'Currency (e.g. INR)')),
                    TextField(controller: subtotal, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Subtotal')),
                    TextField(controller: discount, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Discount total')),
                    TextField(controller: tax, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Tax total')),
                    TextField(controller: total, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Grand total')),
                    TextField(controller: lines, minLines: 5, maxLines: 12, decoration: const InputDecoration(labelText: 'Line items JSON (description, quantity, rate, tax_amount, line_total)')),
                    TextField(controller: reason, decoration: const InputDecoration(labelText: 'Rejection reason (optional)')),
                    const SizedBox(height: 12),
                    const Align(alignment: Alignment.centerLeft, child: Text('Activity history', style: TextStyle(fontWeight: FontWeight.bold))),
                    ...history.map((event) => ListTile(dense: true, title: Text((event as Map<String, dynamic>)['event_type'] as String? ?? 'Document event'), subtitle: Text((event['created_at'] as String? ?? '').replaceFirst('T', ' ')))),
                  ],
                ),
              ),
            ),
            actions: [
              TextButton(onPressed: () => Navigator.pop(dialogContext, 'cancel'), child: const Text('Cancel')),
              TextButton(onPressed: () => Navigator.pop(dialogContext, 'extract'), child: const Text('Run AI extraction')),
              TextButton(onPressed: () => Navigator.pop(dialogContext, 'reject'), child: const Text('Reject')),
              FilledButton(onPressed: () => Navigator.pop(dialogContext, 'save'), child: const Text('Save review')),
            ],
          ),
        );
        if (action == 'extract') {
          final result = await _api.extractDocument(businessId, document['id'] as String);
          if (mounted) setState(() => _notice = 'AI extraction returned unverified values. Reopen Review bill to verify and correct them. Confidence fields: ${(result['field_confidence'] as Map<String, dynamic>? ?? {}).length}.');
          return;
        }
        if (action == 'reject') {
          if (reason.text.trim().length < 3) throw const FormatException('Enter a rejection reason of at least 3 characters.');
          await _api.rejectDocument(businessId, document['id'] as String, reason.text.trim());
          if (mounted) setState(() => _notice = 'Document rejected. No stock or balances changed.');
          return;
        }
        if (action != 'save') return;
        final parsedLines = jsonDecode(lines.text);
        if (parsedLines is! List) throw const FormatException('Line items must be a JSON array.');
        final review = await _api.saveDocumentReview(businessId, document['id'] as String, {
          'document_type': type.text.trim(),
          'supplier_name': supplier.text.trim(),
          'invoice_number': invoice.text.trim(),
          'invoice_date': date.text.trim(),
          'currency': currency.text.trim().toUpperCase(),
          'subtotal': subtotal.text.trim(),
          'discount_total': discount.text.trim().isEmpty ? '0.00' : discount.text.trim(),
          'tax_total': tax.text.trim(),
          'grand_total': total.text.trim(),
          'line_items': parsedLines,
        });
        final errors = (review['validation_errors'] as List<dynamic>? ?? []);
        if (review['approval_allowed'] != true) {
          if (mounted) setState(() => _notice = 'Review saved with validation issues: ${errors.map((e) => (e as Map<String, dynamic>)['code']).join(', ')}. Correct them and review again.');
          return;
        }
        if (!mounted) return;
        final confirm = await showDialog<bool>(
          context: context,
          builder: (dialogContext) => AlertDialog(
            title: const Text('Approve reviewed document?'),
            content: const Text('Validation passed. This creates one reviewed source-document record. It does not post stock or accounting ledger movements.'),
            actions: [
              TextButton(onPressed: () => Navigator.pop(dialogContext, false), child: const Text('Keep in review')),
              FilledButton(onPressed: () => Navigator.pop(dialogContext, true), child: const Text('Approve & record')),
            ],
          ),
        );
        if (confirm == true) {
          final result = await _api.approveDocument(businessId, document['id'] as String);
          if (mounted) setState(() => _notice = result['already_recorded'] == true ? 'Already recorded; no duplicate created.' : 'Approved source record saved once. Inventory and accounting ledgers are unchanged.');
        } else if (mounted) {
          setState(() => _notice = 'Review saved. Approval is still pending.');
        }
      } finally {
        type.dispose(); supplier.dispose(); invoice.dispose(); date.dispose(); currency.dispose();
        subtotal.dispose(); discount.dispose(); tax.dispose(); total.dispose(); lines.dispose(); reason.dispose();
      }
      final latestFiles = (await _api.files()).whereType<Map<String, dynamic>>().toList();
      if (mounted) setState(() => _files = latestFiles);
    });
  }

  Future<void> _previewCsv(String fileId) async {
    await _run(() async {
      final preview = await _api.csvPreview(fileId);
      if (!mounted) return;
      final columns = (preview['columns'] as List<dynamic>).cast<String>();
      final rows = (preview['rows'] as List<dynamic>).cast<Map<String, dynamic>>();
      await showDialog<void>(
        context: context,
        builder: (dialogContext) => AlertDialog(
          title: Text('CSV preview · ${preview['file_name']}'),
          content: SizedBox(
            width: double.maxFinite,
            child: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: DataTable(
                columns: columns.map((column) => DataColumn(label: Text(column))).toList(),
                rows: rows.map((row) {
                  final values = row['values'] as Map<String, dynamic>;
                  return DataRow(
                    cells: columns.map((column) => DataCell(Text(values[column]?.toString() ?? '—'))).toList(),
                  );
                }).toList(),
              ),
            ),
          ),
          actions: [
            const Padding(
              padding: EdgeInsets.only(left: 12),
              child: Text('Read-only preview. Nothing has been posted.', style: TextStyle(fontSize: 11)),
            ),
            TextButton(onPressed: () => Navigator.of(dialogContext).pop(), child: const Text('Close')),
          ],
        ),
      );
    });
  }

  Future<void> _signOut() async {
    await _run(() async {
      try {
        await _api.logout();
      } finally {
        if (mounted) {
          setState(() {
            _stage = _OnboardingStage.account;
            _userName = null;
            _workspaceId = null;
            _workspaceLabel = null;
            _businessId = null;
            _businessLabel = null;
            _workspaces = [];
            _businesses = [];
            _files = [];
            _suppliers = [];
            _customers = [];
            _units = [];
            _products = [];
            _selectedProductId = null;
            _productUnitId = null;
            _priceUnitId = null;
            _conversionFromUnitId = null;
            _conversionToUnitId = null;
            _priceSupplierId = null;
            _priceSourceFileId = null;
            _quotedPrice.clear();
            _priceQuantity.text = '1';
            _discountPerUnit.text = '0';
            _aliasName.clear();
            _conversionFactor.clear();
            _priceSourceRow.clear();
            _priceHistory = null;
            _selectedFilePath = null;
            _selectedFileName = null;
          });
        }
      }
    });
  }

  @override
  void dispose() {
    _api.close();
    _email.dispose();
    _displayName.dispose();
    _password.dispose();
    _workspaceName.dispose();
    _businessCode.dispose();
    _businessName.dispose();
    _timezone.dispose();
    _supplierCode.dispose();
    _supplierName.dispose();
    _customerCode.dispose();
    _customerName.dispose();
    _unitCode.dispose();
    _unitName.dispose();
    _productSku.dispose();
    _productName.dispose();
    _quotedPrice.dispose();
    _aliasName.dispose();
    _conversionFactor.dispose();
    _priceSourceRow.dispose();
    _priceQuantity.dispose();
    _discountPerUnit.dispose();
    super.dispose();
  }

  String get _title => switch (_stage) {
        _OnboardingStage.account => _registerMode ? 'Create your account' : 'Welcome back',
        _OnboardingStage.workspace => 'Create your workspace',
        _OnboardingStage.business => 'Set up your business',
        _OnboardingStage.documents => 'Bring in your records',
      };

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('ProfitLens'),
        actions: [
          if (_userName != null)
            IconButton(
              tooltip: 'Sign out',
              onPressed: _busy ? null : _signOut,
              icon: const Icon(Icons.logout_rounded),
            ),
          IconButton(
            tooltip: 'Check API connection again',
            onPressed: () => setState(() => _apiStatus = _checkApi()),
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: SafeArea(
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 620),
            child: ListView(
              padding: const EdgeInsets.fromLTRB(22, 18, 22, 32),
              children: [
                Text(
                  'BUSINESS CLARITY, BUILT FROM YOUR RECORDS',
                  style: Theme.of(context).textTheme.labelSmall?.copyWith(
                        color: const Color(0xFF83CDBE),
                        letterSpacing: 1.5,
                        fontWeight: FontWeight.bold,
                      ),
                ),
                const SizedBox(height: 16),
                Text(
                  'See where your business makes and loses money.',
                  style: Theme.of(context).textTheme.headlineMedium?.copyWith(
                        fontWeight: FontWeight.w700,
                        height: 1.12,
                      ),
                ),
                const SizedBox(height: 10),
                FutureBuilder<String>(
                  future: _apiStatus,
                  builder: (context, snapshot) => Text(
                    snapshot.data ?? 'Checking API connection…',
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(
                          color: const Color(0xFF91A8BD),
                        ),
                  ),
                ),
                const SizedBox(height: 24),
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(20),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: Text(_title, style: Theme.of(context).textTheme.titleLarge),
                            ),
                            Text(
                              '${_stage.index + 1}/4',
                              style: Theme.of(context).textTheme.labelSmall?.copyWith(
                                    color: const Color(0xFF83CDBE),
                                  ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 18),
                        if (_error != null) _MessageCard(text: _error!, error: true),
                        if (_notice != null) _MessageCard(text: _notice!, error: false),
                        if (_stage == _OnboardingStage.account) ..._accountFields(),
                        if (_stage == _OnboardingStage.workspace) ..._workspaceFields(),
                        if (_stage == _OnboardingStage.business) ..._businessFields(),
                        if (_stage == _OnboardingStage.documents) ..._documentFields(),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 18),
                Text(
                  'Your source files remain private to your workspace. Uploading does not post financial or inventory changes.',
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(
                        color: const Color(0xFF8295AA),
                        height: 1.5,
                      ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  List<Widget> _accountFields() => [
        if (_registerMode)
          _InputField(controller: _displayName, label: 'Full name', hint: 'Your name'),
        _InputField(controller: _email, label: 'Email address', hint: 'you@business.com', keyboardType: TextInputType.emailAddress),
        _InputField(controller: _password, label: 'Password', hint: 'At least 12 characters', obscure: true),
        const SizedBox(height: 8),
        FilledButton(
          onPressed: _busy ? null : _submitAccount,
          child: Text(_busy ? 'Please wait…' : _registerMode ? 'Create account and continue' : 'Sign in securely'),
        ),
        TextButton(
          onPressed: _busy
              ? null
              : () => setState(() {
                    _registerMode = !_registerMode;
                    _error = null;
                  }),
          child: Text(_registerMode ? 'Already have an account? Sign in' : 'New to ProfitLens? Create account'),
        ),
      ];

  List<Widget> _workspaceFields() => [
        _InputField(controller: _workspaceName, label: 'Workspace name'),
        DropdownButtonFormField<String>(
          value: _currency,
          decoration: const InputDecoration(labelText: 'Base currency'),
          items: const [
            DropdownMenuItem(value: 'INR', child: Text('INR — Indian Rupee')),
            DropdownMenuItem(value: 'USD', child: Text('USD — US Dollar')),
            DropdownMenuItem(value: 'EUR', child: Text('EUR — Euro')),
            DropdownMenuItem(value: 'GBP', child: Text('GBP — Pound Sterling')),
            DropdownMenuItem(value: 'AED', child: Text('AED — UAE Dirham')),
          ],
          onChanged: (value) => setState(() => _currency = value ?? 'INR'),
        ),
        const SizedBox(height: 8),
        FilledButton(onPressed: _busy ? null : _createWorkspace, child: Text(_busy ? 'Creating…' : 'Create workspace')),
      ];

  List<Widget> _businessFields() => [
        _InputField(controller: _businessName, label: 'Business name'),
        _InputField(controller: _businessCode, label: 'Business code'),
        _InputField(controller: _timezone, label: 'Business timezone'),
        const SizedBox(height: 8),
        FilledButton(onPressed: _busy ? null : _createBusiness, child: Text(_busy ? 'Saving…' : 'Save business profile')),
      ];

  List<Widget> _documentFields() => [
        if (_workspaces.length > 1)
          DropdownButtonFormField<String>(
            value: _workspaceId,
            decoration: const InputDecoration(labelText: 'Workspace'),
            items: _workspaces.map((item) => DropdownMenuItem(
              value: item['workspace_id'] as String,
              child: Text(item['name'] as String? ?? 'Workspace'),
            )).toList(),
            onChanged: _busy ? null : (value) {
              final selected = _workspaces.firstWhere((item) => item['workspace_id'] == value);
              _run(() => _activateWorkspace(selected));
            },
          ),
        if (_businesses.length > 1)
          DropdownButtonFormField<String>(
            value: _businessId,
            decoration: const InputDecoration(labelText: 'Business'),
            items: _businesses.map((item) => DropdownMenuItem(
              value: item['id'] as String,
              child: Text(item['legal_name'] as String? ?? 'Business'),
            )).toList(),
            onChanged: (value) {
              final selected = _businesses.firstWhere((item) => item['id'] == value);
              _run(() async {
                _selectBusiness(selected);
                await _loadParties(selected['id'] as String);
                await _loadCatalogue(selected['id'] as String);
              });
            },
          ),
        _ContextTile(label: 'ACTIVE WORKSPACE', value: _workspaceLabel ?? 'Workspace', detail: _currency),
        _ContextTile(label: 'BUSINESS PROFILE', value: _businessLabel ?? 'Business', detail: _businessCode.text),
        const Divider(height: 32),
        Text('Product catalogue', style: Theme.of(context).textTheme.titleLarge),
        const SizedBox(height: 8),
        Text('Measurement units', style: Theme.of(context).textTheme.titleSmall),
        _InputField(controller: _unitCode, label: 'Unit code'),
        _InputField(controller: _unitName, label: 'Unit name'),
        DropdownButtonFormField<String>(
          value: _unitDimension,
          decoration: const InputDecoration(labelText: 'Measurement dimension'),
          items: const [
            DropdownMenuItem(value: 'COUNT', child: Text('Count')),
            DropdownMenuItem(value: 'MASS', child: Text('Mass')),
            DropdownMenuItem(value: 'VOLUME', child: Text('Volume')),
            DropdownMenuItem(value: 'LENGTH', child: Text('Length')),
            DropdownMenuItem(value: 'AREA', child: Text('Area')),
            DropdownMenuItem(value: 'TIME', child: Text('Time')),
            DropdownMenuItem(value: 'OTHER', child: Text('Other')),
          ],
          onChanged: (value) => setState(() => _unitDimension = value ?? 'COUNT'),
        ),
        FilledButton.tonal(onPressed: _busy ? null : _createUnit, child: const Text('Add measurement unit')),
        ..._units.take(10).map((item) => ListTile(
          dense: true,
          leading: const Icon(Icons.straighten_rounded),
          title: Text(item['display_name'] as String? ?? 'Unit'),
          subtitle: Text('${item['unit_code']} · ${item['dimension_key']}'),
        )),
        const Divider(height: 24),
        Text('Products', style: Theme.of(context).textTheme.titleSmall),
        _InputField(controller: _productSku, label: 'SKU (optional)'),
        _InputField(controller: _productName, label: 'Product name'),
        DropdownButtonFormField<String>(
          value: _productUnitId,
          decoration: const InputDecoration(labelText: 'Base unit'),
          items: _units.map((item) => DropdownMenuItem(
            value: item['id'] as String,
            child: Text('${item['unit_code']} · ${item['display_name']}'),
          )).toList(),
          onChanged: (value) => setState(() => _productUnitId = value),
        ),
        FilledButton.tonal(onPressed: _busy || _productUnitId == null ? null : _createProduct, child: const Text('Add product')),
        ..._products.take(10).map((item) => ListTile(
          dense: true,
          leading: const Icon(Icons.inventory_2_outlined),
          title: Text(item['name'] as String? ?? 'Product'),
          subtitle: Text('${item['sku'] ?? 'No SKU'} · ${item['base_unit_code'] ?? ''}'),
        )),
        if (_products.isNotEmpty) ...[
          const Divider(height: 24),
          DropdownButtonFormField<String>(
            value: _selectedProductId,
            decoration: const InputDecoration(labelText: 'Product'),
            items: _products.map((item) => DropdownMenuItem(
              value: item['id'] as String,
              child: Text(item['name'] as String? ?? 'Product'),
            )).toList(),
            onChanged: _busy ? null : (value) { if (value != null) _selectProduct(value); },
          ),
          Text('Product aliases', style: Theme.of(context).textTheme.labelLarge),
          _InputField(controller: _aliasName, label: 'Alternate name from a bill or supplier file'),
          FilledButton.tonal(
            onPressed: _busy ? null : _createProductAlias,
            child: const Text('Add alias to selected product'),
          ),
          const Divider(height: 20),
          Text('Confirm pack/unit conversion', style: Theme.of(context).textTheme.labelLarge),
          DropdownButtonFormField<String>(
            value: _conversionFromUnitId,
            decoration: const InputDecoration(labelText: 'From unit'),
            items: _units.map((item) => DropdownMenuItem(
              value: item['id'] as String,
              child: Text('${item['unit_code']} · ${item['display_name']}'),
            )).toList(),
            onChanged: (value) => setState(() => _conversionFromUnitId = value),
          ),
          DropdownButtonFormField<String>(
            value: _conversionToUnitId,
            decoration: const InputDecoration(labelText: 'To unit'),
            items: _units.map((item) => DropdownMenuItem(
              value: item['id'] as String,
              child: Text('${item['unit_code']} · ${item['display_name']}'),
            )).toList(),
            onChanged: (value) => setState(() => _conversionToUnitId = value),
          ),
          _InputField(controller: _conversionFactor, label: 'Target units in one source unit'),
          FilledButton.tonal(
            onPressed: _busy || _conversionFromUnitId == null || _conversionToUnitId == null || _conversionFromUnitId == _conversionToUnitId ? null : _createUnitConversion,
            child: const Text('Confirm conversion'),
          ),
          const Text('Example: 1 case = 12 each. Confirmed conversions are audited and can be revoked before replacement.', style: TextStyle(fontSize: 11, color: Color(0xFF91A8BD))),
          const Divider(height: 20),
          Text('Supplier price intelligence', style: Theme.of(context).textTheme.labelLarge),
          DropdownButtonFormField<String>(
            value: _priceUnitId,
            decoration: const InputDecoration(labelText: 'Quoted unit'),
            items: _units.map((item) => DropdownMenuItem(
              value: item['id'] as String,
              child: Text('${item['unit_code']} · ${item['display_name']}'),
            )).toList(),
            onChanged: (value) => setState(() => _priceUnitId = value),
          ),
          DropdownButtonFormField<String>(
            value: _priceSupplierId,
            decoration: const InputDecoration(labelText: 'Supplier'),
            items: _suppliers.map((item) => DropdownMenuItem(
              value: item['id'] as String,
              child: Text(item['display_name'] as String? ?? 'Supplier'),
            )).toList(),
            onChanged: _busy ? null : (value) => setState(() => _priceSupplierId = value),
          ),
          _InputField(controller: _quotedPrice, label: 'Quoted price ($_currency)'),
          DropdownButtonFormField<String>(
            value: _priceSourceFileId,
            decoration: const InputDecoration(labelText: 'CSV source file (optional)'),
            items: [
              const DropdownMenuItem<String>(value: null, child: Text('Manual observation')),
              ..._files.where((file) =>
                (file['file_name'] as String? ?? '').toLowerCase().endsWith('.csv') &&
                (file['business_id'] == null || file['business_id'] == _businessId)
              ).map((file) => DropdownMenuItem(
                value: file['id'] as String,
                child: Text(file['file_name'] as String? ?? 'CSV file'),
              )),
            ],
            onChanged: (value) => setState(() {
              _priceSourceFileId = value;
              _priceSourceRow.clear();
            }),
          ),
          if (_priceSourceFileId != null) _InputField(controller: _priceSourceRow, label: 'Source row number'),
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: const Text('Tax inclusive'),
            value: _taxInclusive,
            onChanged: (value) => setState(() => _taxInclusive = value),
          ),
          FilledButton.tonal(
            onPressed: _busy || _priceSupplierId == null || _selectedProductId == null ? null : _createSupplierPrice,
            child: const Text('Record supplier price'),
          ),
          if (_priceHistory != null) ...[
            Text('${(_priceHistory!['summary'] as Map<String, dynamic>)['observation_count']} price observations · ${(_priceHistory!['summary'] as Map<String, dynamic>)['latest_comparable_supplier_count']} latest comparable supplier prices', style: Theme.of(context).textTheme.bodySmall),
            ...(((_priceHistory!['summary'] as Map<String, dynamic>)['supplier_trends'] as List<dynamic>).map((entry) {
              final trend = entry as Map<String, dynamic>;
              return ListTile(
                dense: true,
                leading: const Icon(Icons.trending_up_rounded),
                title: Text('${trend['supplier_name']} · ${trend['tax_basis']}'),
                subtitle: Text('Previous ${trend['previous_price']} → latest ${trend['latest_price']}'),
                trailing: Text('${trend['direction']} ${trend['change_percent']}%'),
              );
            })),
            if ((_priceHistory!['summary'] as Map<String, dynamic>)['outlier_status'] == 'INSUFFICIENT_DATA')
              Text('Outlier screening needs at least five comparable suppliers in the same tax basis.', style: Theme.of(context).textTheme.bodySmall),
            ...(((_priceHistory!['summary'] as Map<String, dynamic>)['outlier_flags'] as List<dynamic>).map((entry) {
              final flag = entry as Map<String, dynamic>;
              return ListTile(
                dense: true,
                leading: const Icon(Icons.warning_amber_rounded),
                title: Text('Potential price outlier: ${flag['supplier_name']}'),
                subtitle: Text('${flag['normalized_unit_price']} vs median ${flag['median_price']}'),
              );
            })),
            ...((_priceHistory!['prices'] as List<dynamic>).take(10)).map((entry) {
              final price = entry as Map<String, dynamic>;
              return ListTile(
                dense: true,
                title: Text(price['supplier_name'] as String? ?? 'Supplier'),
                subtitle: Text('${price['quoted_price']} ${price['currency']} / ${price['unit_code']} · net ${price['normalized_unit_price'] ?? 'n/a'} · qty ${price['quantity']} · discount ${price['discount_per_unit']} · ${(price['tax_inclusive'] == true || price['tax_inclusive'] == 1) ? 'tax incl.' : 'tax excl.'}${price['source_file_name'] == null ? ' · Manual' : ' · ${price['source_file_name']} row ${price['source_row_number']}'}'),
                trailing: Text(price['normalized_unit_price']?.toString() ?? 'Conversion needed'),
              );
            }),
          ],
          Text('Prices use the selected unit and are normalized only when a confirmed conversion exists. Tax-inclusive and tax-exclusive prices remain separate; FX is not applied.', style: Theme.of(context).textTheme.bodySmall?.copyWith(color: const Color(0xFF91A8BD))),
        ],
        const Divider(height: 32),

        const SizedBox(height: 16),
        Text('Suppliers', style: Theme.of(context).textTheme.titleSmall),
        _InputField(controller: _supplierCode, label: 'Supplier code'),
        _InputField(controller: _supplierName, label: 'Supplier name'),
        FilledButton.tonal(onPressed: _busy ? null : _createSupplier, child: const Text('Add supplier')),
        ..._suppliers.take(10).map((item) => ListTile(
          dense: true,
          leading: const Icon(Icons.storefront_outlined),
          title: Text(item['display_name'] as String? ?? 'Supplier'),
          subtitle: Text(item['code'] as String? ?? ''),
        )),
        const Divider(height: 28),
        Text('Customers', style: Theme.of(context).textTheme.titleSmall),
        _InputField(controller: _customerCode, label: 'Customer code'),
        _InputField(controller: _customerName, label: 'Customer name'),
        FilledButton.tonal(onPressed: _busy ? null : _createCustomer, child: const Text('Add customer')),
        ..._customers.take(10).map((item) => ListTile(
          dense: true,
          leading: const Icon(Icons.person_outline),
          title: Text(item['display_name'] as String? ?? 'Customer'),
          subtitle: Text(item['code'] as String? ?? ''),
        )),
        Text(
          'Contact details are intentionally not collected in this initial master-data step.',
          style: Theme.of(context).textTheme.bodySmall?.copyWith(color: const Color(0xFF91A8BD)),
        ),


        const Divider(height: 32),
        Text('AI Business Decision Assistant', style: Theme.of(context).textTheme.titleLarge),
        const Text('Grounded answers from posted expenses and complaint records. Unsupported questions are declined.'),
        const SizedBox(height: 8),
        TextField(controller: _f10Question, minLines: 2, maxLines: 4, decoration: const InputDecoration(labelText: 'Ask a business question')),
        FilledButton.icon(onPressed: _busy ? null : _askDecisionAssistant, icon: const Icon(Icons.auto_awesome), label: const Text('Ask F10')),
        if (_f10Result != null) ...[
          Card(child: Padding(padding: const EdgeInsets.all(14), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('${(_f10Result!['answer'] as Map<String, dynamic>)['status']} · ${((( _f10Result!['answer'] as Map<String, dynamic>)['confidence'] as num) * 100).toStringAsFixed(0)}% confidence', style: Theme.of(context).textTheme.titleSmall),
            const SizedBox(height: 8),
            Text(((_f10Result!['answer'] as Map<String, dynamic>)['answer'] as String?) ?? ''),
            const SizedBox(height: 8),
            ...(((_f10Result!['answer'] as Map<String, dynamic>)['citations'] as List<dynamic>? ?? []).map((item) {
              final citation = item as Map<String, dynamic>;
              return ListTile(dense: true, leading: const Icon(Icons.verified_outlined), title: Text('Source ${citation['source']} · ${citation['table']}'), subtitle: Text(citation['reference'] as String? ?? ''));
            })),
            Wrap(spacing: 8, children: [
              TextButton(onPressed: _busy ? null : () => _f10Feedback(_f10Result!['message_id'] as String, 'HELPFUL'), child: const Text('Helpful')),
              TextButton(onPressed: _busy ? null : () => _f10Feedback(_f10Result!['message_id'] as String, 'NOT_HELPFUL'), child: const Text('Not helpful')),
              TextButton(onPressed: _busy ? null : () => _f10Feedback(_f10Result!['message_id'] as String, 'REPORT_ISSUE'), child: const Text('Report issue')),
            ]),
            ...(((_f10Result!['proposals'] as List<dynamic>? ?? []).map((item) {
              final proposal = item as Map<String, dynamic>;
              return ListTile(
                title: Text(proposal['description'] as String? ?? 'Suggested action'),
                subtitle: Text('Owner review · ${proposal['status']}'),
                trailing: proposal['status'] == 'PENDING' ? Wrap(children: [
                  IconButton(tooltip: 'Confirm suggestion', onPressed: _busy ? null : () => _f10ProposalDecision(proposal['id'] as String, 'CONFIRMED'), icon: const Icon(Icons.check_circle_outline)),
                  IconButton(tooltip: 'Dismiss suggestion', onPressed: _busy ? null : () => _f10ProposalDecision(proposal['id'] as String, 'DISMISSED'), icon: const Icon(Icons.close)),
                ]) : null,
              );
            }))),
            const Text('Owner confirmation records a decision only. It does not execute a purchase, payment, refund or ledger action.'),
          ]))),
        ],

        if (_files.isNotEmpty) ...[
          const SizedBox(height: 8),
          Text('Recent source files', style: Theme.of(context).textTheme.titleSmall),
          ..._files.take(10).map((item) => ListTile(
            dense: true,
            leading: const Icon(Icons.description_outlined, color: Color(0xFF83CDBE)),
            title: Text(item['file_name'] as String? ?? 'Source document', maxLines: 1, overflow: TextOverflow.ellipsis),
            subtitle: Text((item['status'] as String? ?? 'STORED').toLowerCase()),
            trailing: Row(mainAxisSize: MainAxisSize.min, children: [
              if ((item['file_name'] as String? ?? '').toLowerCase().endsWith('.csv'))
                TextButton(onPressed: _busy ? null : () => _previewCsv(item['id'] as String), child: const Text('Preview')),
              TextButton(onPressed: _busy ? null : () => _reviewDocument(item['id'] as String), child: const Text('Review bill')),
            ]),
          )),
        ],
        OutlinedButton.icon(
          onPressed: _busy ? null : _chooseFile,
          icon: const Icon(Icons.attach_file_rounded),
          label: Text(_selectedFileName ?? 'Choose bill, report or spreadsheet'),
        ),
        if (_selectedFileName != null)
          FilledButton(
            onPressed: _busy ? null : _uploadFile,
            child: Text(_busy ? 'Uploading securely…' : 'Upload source document'),
          ),
        const SizedBox(height: 8),
        Text(
          'Supports photo, PDF, CSV, XLS and XLSX files up to 20 MB. Human review and approval are available; OCR extraction and ledger posting are not configured yet.',
          style: Theme.of(context).textTheme.bodySmall?.copyWith(
                color: const Color(0xFF91A8BD),
                height: 1.5,
              ),
        ),
        TextButton(
          onPressed: _busy ? null : () => setState(() => _stage = _OnboardingStage.business),
          child: const Text('Add another business profile'),
        ),
      ];
}

class _InputField extends StatelessWidget {
  const _InputField({
    required this.controller,
    required this.label,
    this.hint,
    this.obscure = false,
    this.keyboardType,
  });

  final TextEditingController controller;
  final String label;
  final String? hint;
  final bool obscure;
  final TextInputType? keyboardType;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 13),
      child: TextField(
        controller: controller,
        obscureText: obscure,
        keyboardType: keyboardType,
        decoration: InputDecoration(labelText: label, hintText: hint),
        onChanged: (_) {
          // The enclosing screen owns validation state; text edits are local until submit.
        },
      ),
    );
  }
}

class _ContextTile extends StatelessWidget {
  const _ContextTile({required this.label, required this.value, required this.detail});

  final String label;
  final String value;
  final String detail;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: ListTile(
        title: Text(label, style: Theme.of(context).textTheme.labelSmall?.copyWith(color: const Color(0xFF83CDBE))),
        subtitle: Text(value),
        trailing: Text(detail, style: Theme.of(context).textTheme.labelSmall),
      ),
    );
  }
}

class _MessageCard extends StatelessWidget {
  const _MessageCard({required this.text, required this.error});

  final String text;
  final bool error;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(10),
        color: error ? const Color(0xFF532A35) : const Color(0xFF183D3A),
      ),
      child: Text(text, style: TextStyle(color: error ? const Color(0xFFFFC4C4) : const Color(0xFFB6E9D2))),
    );
  }
}
