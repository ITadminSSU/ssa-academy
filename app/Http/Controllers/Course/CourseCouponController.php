<?php

namespace App\Http\Controllers\Course;

use Inertia\Inertia;
use Inertia\Response;
use App\Http\Controllers\Controller;
use App\Http\Requests\CourseCouponRequest;
use App\Models\Course\Course;
use App\Models\Course\CourseCoupon;
use App\Models\Course\CourseCouponAssignedEmail;
use App\Models\Course\CourseCouponLabel;
use App\Support\CourseCouponStatus;
use App\Services\Course\CourseCouponService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Models\PaymentHistory;

class CourseCouponController extends Controller
{
   public function __construct(private CourseCouponService $courseCoupon) {}

   /**
    * Display a listing of coupons
    */
   public function index(Request $request): Response
   {
      $courses = $this->courseCoupon->getCoursesList($request->all());
      $reportFilter = $this->reportFilter($request);
      $coupons = $this->courseCoupon->getCouponsList($request->all(), true, $reportFilter);

      return Inertia::render('dashboard/courses/coupons/index', [
         'courses' => $courses,
         'coupons' => $coupons,
         'couponLabels' => CourseCouponLabel::query()->orderBy('name')->get(['id', 'name', 'color']),
         'couponReport' => $this->courseCoupon->couponStatusReport($reportFilter),
         'reportFilter' => $reportFilter,
      ]);
   }

   /**
    * Store a newly created coupon
    */
   public function store(CourseCouponRequest $request)
   {
      $payload = $this->normalizeCouponPayload($request->validated());
      $emails = $this->pullAssignedEmails($payload);
      $payload['course_id'] = $payload['course_id'] ?? null;
      $payload['created_by'] = $request->user()->id;

      $coupon = DB::transaction(function () use ($payload, $emails) {
         $coupon = CourseCoupon::create($payload);

         if (is_array($emails)) {
            $coupon->replaceAssignedEmails($emails);
         }

         return $coupon;
      });
      $this->courseCoupon->makeCatalogExclusive($coupon);

      return redirect()
         ->route('course-coupons.index')
         ->with('success', 'Coupon created successfully.');
   }

   /**
    * Update the specified coupon
    */
   public function update(CourseCouponRequest $request, CourseCoupon $coupon)
   {
      $payload = $this->normalizeCouponPayload($request->validated());
      $emails = $this->pullAssignedEmails($payload);

      DB::transaction(function () use ($coupon, $payload, $emails) {
         $coupon->update($payload);

         if (is_array($emails)) {
            $coupon->replaceAssignedEmails($emails);
         }
      });
      $this->courseCoupon->makeCatalogExclusive($coupon->fresh() ?? $coupon);

      return redirect()
         ->route('course-coupons.index')
         ->with('success', 'Coupon updated successfully.');
   }

   /**
    * Remove the specified coupon
    */
   public function destroy(CourseCoupon $coupon)
   {
      $coupon->delete();

      return redirect()
         ->route('course-coupons.index')
         ->with('success', 'Coupon deleted successfully.');
   }

   /**
    * Bulk delete coupons
    */
   public function bulkDestroy(Request $request)
   {
      $request->validate([
         'ids' => 'required|array|min:1',
         'ids.*' => 'exists:course_coupons,id',
      ]);

      if (CourseCoupon::assignedEmailTableAvailable()) {
         CourseCouponAssignedEmail::query()->whereIn('course_coupon_id', $request->ids)->delete();
      }

      $deleted = CourseCoupon::whereIn('id', $request->ids)->delete();

      return redirect()
         ->route('course-coupons.index')
         ->with('success', "{$deleted} coupon(s) deleted successfully.");
   }

   /**
    * Get coupon usage details
    */
   public function usages(CourseCoupon $coupon)
   {
      $payments = $coupon->usageRecords()
         ->with(['user:id,name,email'])
         ->latest('id')
         ->get();

      $courseIds = $payments
         ->where('purchase_type', Course::class)
         ->pluck('purchase_id')
         ->unique()
         ->filter();

      $titles = $courseIds->isEmpty()
         ? collect()
         : Course::query()->whereIn('id', $courseIds)->pluck('title', 'id');

      $usages = $payments->map(function (PaymentHistory $usage) use ($titles) {
         $usage->user?->setAppends([]);

         return [
            'id' => $usage->id,
            'user_name' => $usage->user?->name ?? 'Deleted User',
            'user_email' => $usage->user?->email ?? '-',
            'course_title' => $titles[$usage->purchase_id] ?? '-',
            'amount' => $usage->amount,
            'date' => $usage->created_at->format('M d, Y H:i'),
         ];
      });

      return response()->json([
         'usages' => $usages->values(),
         'total' => $usages->count(),
      ]);
   }

   public function export(Request $request)
   {
      return $this->courseCoupon->exportCouponsCsv($request->all(), $this->reportFilter($request));
   }

   /**
    * The same status and category chips the summary uses. The list treats a status and a category together.
    *
    * @return array{statuses: list<string>, label_ids: list<int>, uncategorized: bool}
    */
   private function reportFilter(Request $request): array
   {
      $rawStatuses = $request->input('report_statuses', '');

      if (is_array($rawStatuses)) {
         $rawStatuses = implode(',', $rawStatuses);
      }

      $statuses = collect(explode(',', (string) $rawStatuses))
         ->map(fn ($status) => trim((string) $status))
         ->filter(fn (string $status) => in_array($status, CourseCouponStatus::ORDER, true))
         ->unique()
         ->values()
         ->all();

      $rawLabels = $request->input('report_labels', '');

      if (is_array($rawLabels)) {
         $rawLabels = implode(',', $rawLabels);
      }

      $labelIds = collect(explode(',', (string) $rawLabels))
         ->map(fn ($id) => (int) trim((string) $id))
         ->filter(fn (int $id) => $id > 0)
         ->unique()
         ->values()
         ->all();

      return [
         'statuses' => $statuses,
         'label_ids' => $labelIds,
         'uncategorized' => $request->boolean('report_uncategorized'),
      ];
   }

   /**
    * Bulk import coupon codes (supports simple list or multi-column CSV)
    */
   public function import(Request $request)
   {
      $request->validate([
         'csv_content' => 'required|string',
         'import_mode' => 'required|in:simple,csv',
         'on_duplicate' => 'required|in:skip,update',
         'course_id' => 'nullable|exists:courses,id',
         'discount_type' => ['nullable', 'required_if:import_mode,simple', 'in:percentage,fixed'],
         'discount' => ['nullable', 'required_if:import_mode,simple', 'numeric', 'min:0'],
         'valid_from' => 'nullable|date',
         'valid_to' => ['nullable', 'date', 'after:valid_from'],
         'is_active' => 'nullable|boolean',
      ]);

      $content = preg_replace('/^\xEF\xBB\xBF/', '', (string) $request->csv_content) ?? '';
      $lines = preg_split('/\r\n|\n|\r/', $content);
      if ($lines === false) {
         return back()->withErrors(['csv_content' => 'Could not read this file. Save it as a CSV and try again.']);
      }
      $lines = array_values(array_filter(array_map('trim', $lines), fn ($line) => $line !== ''));

      if (empty($lines)) {
         return back()->withErrors(['csv_content' => 'No data provided.']);
      }

      $now = now();
      $userId = $request->user()->id;
      $records = [];
      $errors = [];

      if ($request->import_mode === 'csv') {
         $header = str_getcsv(array_shift($lines));
         $header = array_map(fn($h) => strtolower(trim($h)), $header);
         $namedHeaders = array_values(array_filter($header, fn ($column) => $column !== ''));
         if (count($namedHeaders) !== count(array_unique($namedHeaders))) {
            return back()->withErrors(['csv_content' => 'The CSV header repeats a column name.']);
         }

         $requiredColumns = ['code', 'discount_type', 'discount'];
         $missing = array_diff($requiredColumns, $header);
         if (!empty($missing)) {
            return back()->withErrors(['csv_content' => 'Missing required columns: ' . implode(', ', $missing)]);
         }

         $emailColumn = null;

         foreach (['assigned_emails', 'assigned_email', 'email'] as $candidate) {
            if (in_array($candidate, $header, true)) {
               $emailColumn = $candidate;
               break;
            }
         }

         $hasCategoryColumn = in_array('category', $header, true);
         $labelsByName = [];

         if ($hasCategoryColumn) {
            $labelsByName = CourseCouponLabel::query()
               ->get(['id', 'name'])
               ->mapWithKeys(fn (CourseCouponLabel $label) => [mb_strtolower(trim($label->name)) => $label->id])
               ->all();
         }

         $validCourseIds = \App\Models\Course\Course::pluck('id')->toArray();

         foreach ($lines as $i => $line) {
            $row = str_getcsv($line);
            if (count($row) !== count($header)) {
               $errors[] = "Row " . ($i + 2) . ": column count mismatch.";
               continue;
            }
            $data = array_combine($header, $row);
            if (! is_array($data)) {
               $errors[] = "Row " . ($i + 2) . ": could not read this row.";
               continue;
            }
            $code = strtoupper(trim((string) ($data['code'] ?? '')));
            if (!$code) {
               $errors[] = "Row " . ($i + 2) . ": empty code.";
               continue;
            }
            if (strlen($code) > 255) {
               $errors[] = "Row " . ($i + 2) . ": code is too long.";
               continue;
            }
            $discountType = strtolower(trim((string) ($data['discount_type'] ?? '')));
            if (!in_array($discountType, ['percentage', 'fixed'], true)) {
               $errors[] = "Row " . ($i + 2) . ": invalid discount_type (must be percentage or fixed).";
               continue;
            }
            if (!is_numeric($data['discount'] ?? '') || floatval($data['discount']) < 0) {
               $errors[] = "Row " . ($i + 2) . ": invalid discount value.";
               continue;
            }

            $courseId = !empty($data['course_id']) ? intval($data['course_id']) : null;
            if ($courseId && !in_array($courseId, $validCourseIds)) {
               $errors[] = "Row " . ($i + 2) . ": invalid course_id ({$courseId}).";
               continue;
            }

            $validFrom = $this->importedTimestamp($data['valid_from'] ?? null);
            $validTo = $this->importedTimestamp($data['valid_to'] ?? null);
            if ($validFrom === false || $validTo === false) {
               $errors[] = "Row " . ($i + 2) . ": date must be between 1970 and 2037.";
               continue;
            }

            $record = [
               'code' => $code,
               'course_id' => $courseId,
               'discount_type' => $discountType,
               'discount' => floatval($data['discount']),
               'valid_from' => $validFrom,
               'valid_to' => $validTo,
               'is_active' => array_key_exists('is_active', $data)
                  ? filter_var(trim((string) $data['is_active']), FILTER_VALIDATE_BOOLEAN)
                  : true,
               'created_by' => $userId,
               'created_at' => $now,
               'updated_at' => $now,
            ];

            if ($emailColumn !== null) {
               $withEmails = $this->attachImportedEmailList($record, $data[$emailColumn] ?? null);

               if ($withEmails['invalid']) {
                  $errors[] = "Row " . ($i + 2) . ": invalid email.";
                  continue;
               }

               $record = $withEmails['record'];
            }

            if ($hasCategoryColumn) {
               $categoryName = trim((string) ($data['category'] ?? ''));
               $categoryKey = mb_strtolower($categoryName);

               if ($categoryName === '') {
                  $record['course_coupon_label_id'] = null;
               } elseif (! array_key_exists($categoryKey, $labelsByName)) {
                  $errors[] = 'Row '.($i + 2).': unknown category ('.$categoryName.').';
                  continue;
               } else {
                  $record['course_coupon_label_id'] = $labelsByName[$categoryKey];
               }
            }

            $records[] = $record;
         }
      } else {
         // Simple mode: codes only, shared settings
         $simpleDatesFrom = $this->importedTimestamp($request->valid_from);
         $simpleDatesTo = $this->importedTimestamp($request->valid_to);
         if ($simpleDatesFrom === false || $simpleDatesTo === false) {
            return back()->withErrors(['csv_content' => 'Dates must be between 1970 and 2037.']);
         }

         $splitCodes = preg_split('/[\r\n,]+/', $content);
         $codes = array_unique(array_map(
            fn ($code) => strtoupper(trim((string) $code)),
            array_filter($splitCodes ?: [], fn ($code) => trim((string) $code) !== '')
         ));

         foreach ($codes as $code) {
            if (strlen($code) > 255) {
               $errors[] = 'A code is too long.';
               continue;
            }
            $records[] = [
               'code' => $code,
               'course_id' => $request->course_id ?: null,
               'discount_type' => $request->discount_type,
               'discount' => $request->discount,
               'valid_from' => $simpleDatesFrom,
               'valid_to' => $simpleDatesTo,
               'is_active' => $request->boolean('is_active', true),
               'created_by' => $userId,
               'created_at' => $now,
               'updated_at' => $now,
            ];
         }
      }

      $recordsByCode = [];
      foreach ($records as $record) {
         $recordsByCode[strtoupper((string) $record['code'])] = $record;
      }
      $records = array_values($recordsByCode);
      $allCodes = array_keys($recordsByCode);

      if (empty($records)) {
         $msg = 'No valid coupon codes found.';
         if (!empty($errors)) $msg .= ' Errors: ' . implode(' ', array_slice($errors, 0, 5));
         return back()->withErrors(['csv_content' => $msg]);
      }

      $existingCoupons = CourseCoupon::query()
         ->where(function ($query) use ($allCodes) {
            foreach (array_chunk($allCodes, 500) as $chunk) {
               $query->orWhereIn(DB::raw('UPPER(code)'), $chunk);
            }
         })
         ->get()
         ->keyBy(fn (CourseCoupon $coupon) => strtoupper((string) $coupon->code));
      $existingCodes = $existingCoupons->keys()->all();

      $newRecords = array_filter($records, fn($r) => !in_array($r['code'], $existingCodes));
      $duplicateRecords = array_filter($records, fn($r) => in_array($r['code'], $existingCodes));

      $imported = 0;
      $updated = 0;
      $skipped = 0;

      try {
         if (!empty($newRecords)) {
            $emailLists = [];

            foreach ($newRecords as $record) {
               if (array_key_exists('assigned_email_list', $record)) {
                  $emailLists[$record['code']] = $record['assigned_email_list'];
               }
            }

            DB::transaction(function () use ($newRecords, $emailLists) {
               $rows = array_map(function (array $record) {
                  unset($record['assigned_email_list']);

                  return $record;
               }, array_values($newRecords));

               foreach (array_chunk($rows, 200) as $chunk) {
                  CourseCoupon::insert($chunk);
               }
               $this->syncImportedEmailLists($emailLists);
            });
            $imported = count($newRecords);
         }

         if (!empty($duplicateRecords)) {
            if ($request->on_duplicate === 'update') {
               foreach ($duplicateRecords as $record) {
                  $changes = [
                     'course_id' => $record['course_id'],
                     'discount_type' => $record['discount_type'],
                     'discount' => $record['discount'],
                     'valid_from' => $record['valid_from'],
                     'valid_to' => $record['valid_to'],
                     'is_active' => $record['is_active'],
                  ];

                  if (array_key_exists('course_coupon_label_id', $record)) {
                     $changes['course_coupon_label_id'] = $record['course_coupon_label_id'];
                  }

                  if (array_key_exists('assigned_email_list', $record)) {
                     if (Schema::hasColumn('course_coupons', 'assigned_email')) {
                        $changes['assigned_email'] = $record['assigned_email_list'][0] ?? null;
                     }

                     if ($record['assigned_email_list'] !== [] && Schema::hasColumn('course_coupons', 'show_on_catalog')) {
                        $changes['show_on_catalog'] = false;
                     }
                  } elseif (array_key_exists('assigned_email', $record)) {
                     $changes['assigned_email'] = $record['assigned_email'];
                     if ($record['assigned_email'] !== null && Schema::hasColumn('course_coupons', 'show_on_catalog')) {
                        $changes['show_on_catalog'] = false;
                     }
                  }

                  DB::transaction(function () use ($existingCoupons, $record, $changes) {
                     $existingCoupons[$record['code']]->update($changes);

                     if (array_key_exists('assigned_email_list', $record)) {
                        $existingCoupons[$record['code']]->replaceAssignedEmails($record['assigned_email_list']);
                     }
                  });
               }
               $updated = count($duplicateRecords);
            } else {
               $skipped = count($duplicateRecords);
            }
         }
      } catch (QueryException $exception) {
         report($exception);

         return back()->withErrors([
            'csv_content' => 'Could not save these coupons. Check the file for duplicate codes and try again.',
         ]);
      }

      if ($imported === 0 && $updated === 0) {
         return back()->withErrors(['csv_content' => 'All coupon codes already exist and were skipped.']);
      }

      $parts = [];
      if ($imported > 0) $parts[] = "{$imported} created";
      if ($updated > 0) $parts[] = "{$updated} updated";
      if ($skipped > 0) $parts[] = "{$skipped} skipped";
      $message = implode(', ', $parts) . '.';
      if (!empty($errors)) $message .= " " . count($errors) . " row(s) had errors.";

      return redirect()
         ->route('course-coupons.index')
         ->with('success', $message);
   }

   /**
    * Verify a coupon code
    */
   public function verify(Request $request)
   {
      $request->validate([
         'code' => 'required|string',
         'course_id' => 'nullable|exists:courses,id',
      ]);

      $resolved = $this->courseCoupon->resolveCouponForCheckout(
         (string) ($request->course_id ?? ''),
         $request->code,
         $request->user()?->id,
      );

      if (! $resolved['coupon']) {
         return response()->json([
            'valid' => false,
            'message' => $resolved['error'] ?? 'Invalid coupon code.',
         ], 404);
      }

      return response()->json([
         'valid' => true,
         'coupon' => $resolved['coupon'],
      ]);
   }

   /**
    * @param  array<string, mixed>  $payload
    * @return array<string, mixed>
    */
   private function normalizeCouponPayload(array $payload): array
   {
      if (! empty($payload['usage_limit'])) {
         $payload['usage_type'] = 'limited';
      } else {
         $payload['usage_type'] = 'unlimited';
         $payload['usage_limit'] = null;
      }

      $payload['show_on_catalog'] = (bool) ($payload['show_on_catalog'] ?? false);

      if (empty($payload['course_id'])) {
         $payload['show_on_catalog'] = false;
      }

      if (array_key_exists('assigned_emails', $payload) && is_array($payload['assigned_emails'])) {
         $emails = array_values(array_unique(array_map(
            fn ($email) => strtolower(trim((string) $email)),
            $payload['assigned_emails'],
         )));
         $payload['assigned_emails'] = $emails;
         $payload['assigned_email'] = $emails[0] ?? null;

         if ($emails !== []) {
            $payload['show_on_catalog'] = false;
         }
      } elseif (array_key_exists('assigned_email', $payload)) {
         $email = strtolower(trim((string) ($payload['assigned_email'] ?? '')));
         $payload['assigned_email'] = $email === '' ? null : $email;

         if ($payload['assigned_email'] !== null) {
            $payload['show_on_catalog'] = false;
         }
      }

      unset($payload['assigned_emails_invalid']);

      return $payload;
   }

   /**
    * @param  array<string, mixed>  $payload
    * @return list<string>|null
    */
   private function pullAssignedEmails(array &$payload): ?array
   {
      if (! array_key_exists('assigned_emails', $payload)) {
         return null;
      }

      $emails = is_array($payload['assigned_emails']) ? array_values($payload['assigned_emails']) : [];
      unset($payload['assigned_emails']);

      return $emails;
   }

   /**
    * Coupon dates are stored in a MySQL TIMESTAMP column, which cannot hold years outside 1970–2037.
    *
    * @return string|null|false Null when the cell is empty or not a date. False when it is outside the stored range.
    */
   private function importedTimestamp(mixed $value): string|null|false
   {
      $value = trim((string) ($value ?? ''));

      if ($value === '') {
         return null;
      }

      try {
         $parsed = Carbon::parse($value);
      } catch (\Exception) {
         return null;
      }

      if ($parsed->year < 1970 || $parsed->year > 2037) {
         return false;
      }

      return $parsed->format('Y-m-d H:i:s');
   }

   /**
    * @param  array<string, mixed>  $record
    * @return array{record: array<string, mixed>, invalid: bool}
    */
   private function attachImportedEmailList(array $record, mixed $raw): array
   {
      $parsed = CourseCouponAssignedEmail::parseList($raw);

      if ($parsed['invalid'] !== []) {
         return ['record' => $record, 'invalid' => true];
      }

      $emails = $parsed['emails'];

      if (count($emails) > 1 && ! CourseCoupon::assignedEmailTableAvailable()) {
         return ['record' => $record, 'invalid' => true];
      }

      $record['assigned_email_list'] = $emails;

      if (Schema::hasColumn('course_coupons', 'assigned_email')) {
         $record['assigned_email'] = $emails[0] ?? null;
      }

      if ($emails !== [] && Schema::hasColumn('course_coupons', 'show_on_catalog')) {
         $record['show_on_catalog'] = false;
      }

      return ['record' => $record, 'invalid' => false];
   }

   /**
    * @param  array<string, list<string>>  $emailLists
    */
   private function syncImportedEmailLists(array $emailLists): void
   {
      if ($emailLists === [] || ! CourseCoupon::assignedEmailTableAvailable()) {
         return;
      }

      CourseCoupon::query()
         ->whereIn('code', array_keys($emailLists))
         ->get()
         ->each(function (CourseCoupon $coupon) use ($emailLists) {
            $coupon->replaceAssignedEmails($emailLists[$coupon->code] ?? []);
         });
   }
}

