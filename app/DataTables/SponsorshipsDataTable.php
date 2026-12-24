<?php

namespace App\DataTables;

use App\Models\Sponsorship;
use App\Support\DeceasedIdentityIndex;
use Illuminate\Database\Eloquent\Builder as QueryBuilder;
use Illuminate\Support\Facades\Log;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Html\Builder as HtmlBuilder;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class SponsorshipsDataTable extends DataTable
{
    public function dataTable(QueryBuilder $query): EloquentDataTable
    {
        return (new EloquentDataTable($query))
            ->addIndexColumn()
            ->addColumn('sponsor_name', function ($row) {
                // ✅ FIX: عرض الجمعية من sponsor_id الأساسي (بدلاً من many-to-many)
                // السبب: جدول sponsorship_sponsor يحتوي على بيانات خاطئة (403 كفالة تعرض جمعية خاطئة)
                // الحل: استخدام العلاقة الأساسية sponsor() بدلاً من sponsors()

                return $row->sponsor ? $row->sponsor->sponsor_name : ($row->sponsoring_organization ?: '-');
            })
            ->addColumn('sponsoring_organization', function ($row) {
                return $row->sponsoring_organization ?: '-';
            })
            ->editColumn('internal_file_number', function ($row) {
                return $row->internal_file_number ?: '-';
            })
            ->editColumn('external_file_number', function ($row) {
                return $row->external_file_number ?: '-';
            })
            ->editColumn('identity_number', function ($row) {
                return DeceasedIdentityIndex::cell($row->identity_number, DeceasedIdentityIndex::fullLabels());
            })
            ->editColumn('orphan_name', function ($row) {
                return $row->orphan_name ?: '-';
            })
            ->editColumn('guardian_name', function ($row) {
                return $row->guardian_name ?: '-';
            })
            ->addColumn('guardian_identity', function ($row) {
                return DeceasedIdentityIndex::cell($row->guardian_identity_number, DeceasedIdentityIndex::fullLabels());
            })
            ->addColumn('sponsorship_duration', function ($row) {
                if ($row->sponsorship_duration_months) {
                    return $row->sponsorship_duration_months . ' شهر';
                }
                return '-';
            })
            ->addColumn('sponsorship_period', function ($row) {
                $start = $row->sponsorship_start_date ? $row->sponsorship_start_date->format('Y-m-d') : '-';
                $end = $row->sponsorship_end_date ? $row->sponsorship_end_date->format('Y-m-d') : '-';
                return $start . ' → ' . $end;
            })
            ->addColumn('sponsorship_type', function ($row) {
                return $row->sponsorshipType ? $row->sponsorshipType->description : '-';
            })
            ->addColumn('sponsorship_status', function ($row) {
                // عمود نصي بسيط للتصدير (بدون HTML)
                return $row->sponsorshipStatus ? $row->sponsorshipStatus->description : '-';
            })
            ->addColumn('sponsorship_status_dropdown', function ($row) {
                $statuses = \App\Models\SponsorshipStatus::all();
                $options = '';
                foreach ($statuses as $status) {
                    $selected = ($row->sponsorship_status_id == $status->id) ? 'selected' : '';

                    // إضافة أيقونات مميزة لكل حالة
                    $icon = '';
                    if ($status->id == 3 || stripos($status->description, 'محدث') !== false) {
                        $icon = '🟢 '; // نقطة خضراء لـ "محدث"
                    } elseif ($status->id == 5 || stripos($status->description, 'ذهب') !== false || stripos($status->description, 'صرف') !== false) {
                        $icon = '✓ '; // علامة صح لـ "ذهب للصرف"
                    }
                    // إزالة الأيقونة الخاصة بـ "جديد" و "اختبار حالة كفالة جديدة"

                    $options .= '<option value="' . $status->id . '" ' . $selected . '>' . $icon . $status->description . '</option>';
                }

                return '<select class="form-select form-select-sm form-select-solid change-sponsorship-status"
                                data-sponsorship-id="' . $row->id . '"
                                style="min-width: 150px;">
                            ' . $options . '
                        </select>';
            })
            ->addColumn('remaining_days', function ($row) {
                if ($row->remaining_days !== null) {
                    if ($row->remaining_days == 0) {
                        return '<span class="badge badge-danger">منتهية</span>';
                    } elseif ($row->remaining_days <= 30) {
                        return '<span class="badge badge-warning">' . $row->remaining_days . ' يوم</span>';
                    } else {
                        return '<span class="badge badge-success">' . $row->remaining_days . ' يوم</span>';
                    }
                }
                return '<span class="badge badge-secondary">غير محدد</span>';
            })
            ->editColumn('created_at', function ($row) {
                return $row->created_at->format('Y-m-d H:i:s');
            })
            ->addColumn('address', function ($row) {
                // جلب العنوان حسب person_type
                $personType = $row->person_type;

                // للمتوفين: جلب من portal_general_registration_field_values
                if (in_array($personType, ['deceased_father', 'deceased_mother', 'deceased_other'])) {
                    $fileIdNumber = $row->relation_id_number ?: $row->internal_file_number;

                    // البحث بـ file_id_number أولاً
                    if ($fileIdNumber) {
                        $portalValue = \App\Models\PortalGeneralRegistrationFieldValue::where('file_id_number', $fileIdNumber)
                            ->where('field_key', 'field_housing_address_detail')
                            ->first();
                        if ($portalValue && $portalValue->field_value) {
                            return $portalValue->field_value;
                        }
                    }

                    // ✅ fallback: البحث بـ sponsorship_id
                    $portalValue = \App\Models\PortalGeneralRegistrationFieldValue::where('sponsorship_id', $row->id)
                        ->where('field_key', 'field_housing_address_detail')
                        ->first();
                    if ($portalValue && $portalValue->field_value) {
                        return $portalValue->field_value;
                    }

                    if ($row->relationData && $row->relationData->data_current_address) {
                        return $row->relationData->data_current_address;
                    }
                    if ($row->guardianData && $row->guardianData->data_current_address) {
                        return $row->guardianData->data_current_address;
                    }

                    return '-';
                }

                // للمعيل وفرد العائلة واليتيم: جلب من جدول data
                if ($row->relationData && $row->relationData->data_current_address) {
                    return $row->relationData->data_current_address;
                }
                // fallback: جلب من guardianData
                if ($row->guardianData && $row->guardianData->data_current_address) {
                    return $row->guardianData->data_current_address;
                }
                return '-';
            })
            ->addColumn('city', function ($row) {
                // جلب المدينة حسب person_type
                $personType = $row->person_type;

                // للمتوفين: جلب من portal_general_registration_field_values
                if (in_array($personType, ['deceased_father', 'deceased_mother', 'deceased_other'])) {
                    $fileIdNumber = $row->relation_id_number ?: $row->internal_file_number;

                    // البحث بـ file_id_number أولاً
                    if ($fileIdNumber) {
                        $portalValue = \App\Models\PortalGeneralRegistrationFieldValue::where('file_id_number', $fileIdNumber)
                            ->where('field_key', 'field_data_city')
                            ->first();
                        if ($portalValue && $portalValue->field_value) {
                            // قد تكون القيمة هي ID المدينة، فنحتاج جلب الاسم
                            $cityId = $portalValue->field_value;
                            if (is_numeric($cityId)) {
                                $city = \App\Models\City::find($cityId);
                                return $city ? $city->city : $cityId;
                            }
                            return $portalValue->field_value;
                        }
                    }

                    // ✅ fallback: البحث بـ sponsorship_id
                    $portalValue = \App\Models\PortalGeneralRegistrationFieldValue::where('sponsorship_id', $row->id)
                        ->where('field_key', 'field_data_city')
                        ->first();
                    if ($portalValue && $portalValue->field_value) {
                        $cityId = $portalValue->field_value;
                        if (is_numeric($cityId)) {
                            $city = \App\Models\City::find($cityId);
                            return $city ? $city->city : $cityId;
                        }
                        return $portalValue->field_value;
                    }

                    if ($row->relationData && $row->relationData->city) {
                        return $row->relationData->city->city;
                    }
                    if ($row->guardianData && $row->guardianData->city) {
                        return $row->guardianData->city->city;
                    }

                    return '-';
                }

                // للمعيل وفرد العائلة واليتيم: جلب من جدول data
                if ($row->relationData && $row->relationData->city) {
                    return $row->relationData->city->city;
                }
                // fallback: جلب من guardianData
                if ($row->guardianData && $row->guardianData->city) {
                    return $row->guardianData->city->city;
                }
                return '-';
            })
            ->addColumn('province', function ($row) {
                // جلب المحافظة من جدول data عبر relation_id_number
                if ($row->relationData && $row->relationData->province) {
                    return $row->relationData->province->description;
                }
                // fallback: جلب من guardianData
                if ($row->guardianData && $row->guardianData->province) {
                    return $row->guardianData->province->description;
                }
                return '-';
            })
            ->addColumn('bank_name', function ($row) {
                // عرض اسم البنك من الحساب المعتمد فقط (check_account = 1)
                // استخدام relationData (relation_id_number) للحصول على رقم الملف الصحيح
                $fileId = null;
                if ($row->relationData && $row->relationData->file_id_number) {
                    $fileId = $row->relationData->file_id_number;
                } elseif ($row->guardianData && $row->guardianData->file_id_number) {
                    $fileId = $row->guardianData->file_id_number;
                }

                if ($fileId) {
                    $approvedAccount = \App\Models\GuardianBankAccount::where('guardian_registration', $fileId)
                            ->where('check_account', 1)
                            ->first();

                    if ($approvedAccount) {
                        $bankName = $approvedAccount->bank_name;
                        if (is_numeric($bankName)) {
                            $bankModel = \App\Models\BankName::find($bankName);
                            return $bankModel ? $bankModel->description : $bankName;
                        }
                        return $bankName;
                    }
                }
                return '-';
            })
            ->addColumn('account_holder_name', function ($row) {
                // عرض اسم صاحب الحساب من الحساب المعتمد فقط (check_account = 1)
                $fileId = null;
                if ($row->relationData && $row->relationData->file_id_number) {
                    $fileId = $row->relationData->file_id_number;
                } elseif ($row->guardianData && $row->guardianData->file_id_number) {
                    $fileId = $row->guardianData->file_id_number;
                }

                if ($fileId) {
                    $approvedAccount = \App\Models\GuardianBankAccount::where('guardian_registration', $fileId)
                        ->where('check_account', 1)
                        ->first();

                    if ($approvedAccount) {
                        return $approvedAccount->re_guardian_name ?: '-';
                    }
                }
                return '-';
            })
            ->addColumn('account_holder_id', function ($row) {
                // عرض رقم هوية صاحب الحساب من الحساب المعتمد فقط (check_account = 1)
                $fileId = null;
                if ($row->relationData && $row->relationData->file_id_number) {
                    $fileId = $row->relationData->file_id_number;
                } elseif ($row->guardianData && $row->guardianData->file_id_number) {
                    $fileId = $row->guardianData->file_id_number;
                }

                if ($fileId) {
                    $approvedAccount = \App\Models\GuardianBankAccount::where('guardian_registration', $fileId)
                        ->where('check_account', 1)
                        ->first();

                    if ($approvedAccount) {
                        return DeceasedIdentityIndex::cell($approvedAccount->person_owner_identity_number, DeceasedIdentityIndex::fullLabels());
                    }
                }
                return '-';
            })
            ->addColumn('account_phone', function ($row) {
                // عرض رقم الهاتف من الحساب المعتمد فقط (check_account = 1)
                $fileId = null;
                if ($row->relationData && $row->relationData->file_id_number) {
                    $fileId = $row->relationData->file_id_number;
                } elseif ($row->guardianData && $row->guardianData->file_id_number) {
                    $fileId = $row->guardianData->file_id_number;
                }

                if ($fileId) {
                    $approvedAccount = \App\Models\GuardianBankAccount::where('guardian_registration', $fileId)
                        ->where('check_account', 1)
                        ->first();

                    if ($approvedAccount) {
                        return $approvedAccount->re_phone_number ?: '-';
                    }
                }
                return '-';
            })
            ->addColumn('bank_account_numbers', function ($row) {
                // عرض أرقام الحسابات البنكية من الحساب المعتمد فقط (check_account = 1)
                $fileId = null;
                if ($row->relationData && $row->relationData->file_id_number) {
                    $fileId = $row->relationData->file_id_number;
                } elseif ($row->guardianData && $row->guardianData->file_id_number) {
                    $fileId = $row->guardianData->file_id_number;
                }

                if ($fileId) {
                    $approvedAccount = \App\Models\GuardianBankAccount::where('guardian_registration', $fileId)
                        ->where('check_account', 1)
                        ->first();

                    if ($approvedAccount) {
                        $accounts = [];
                        if ($approvedAccount->iban_shekel) {
                            $accounts[] = '<div><strong>شيكل:</strong> ' . $approvedAccount->iban_shekel . '</div>';
                        }
                        if ($approvedAccount->iban_usd) {
                            $accounts[] = '<div><strong>دولار:</strong> ' . $approvedAccount->iban_usd . '</div>';
                        }
                        return !empty($accounts) ? implode('', $accounts) : '-';
                    }
                }
                return '-';
            })
            ->addColumn('iban_shekel_export', function ($row) {
                // حساب شيكل للتصدير (نص بسيط)
                $fileId = null;
                if ($row->relationData && $row->relationData->file_id_number) {
                    $fileId = $row->relationData->file_id_number;
                } elseif ($row->guardianData && $row->guardianData->file_id_number) {
                    $fileId = $row->guardianData->file_id_number;
                }
                if ($fileId) {
                    $approvedAccount = \App\Models\GuardianBankAccount::where('guardian_registration', $fileId)->where('check_account', 1)->first();
                    if ($approvedAccount && $approvedAccount->iban_shekel) {
                        return $approvedAccount->iban_shekel;
                    }
                }
                return '-';
            })
            ->addColumn('iban_usd_export', function ($row) {
                // حساب دولار للتصدير (نص بسيط)
                $fileId = null;
                if ($row->relationData && $row->relationData->file_id_number) {
                    $fileId = $row->relationData->file_id_number;
                } elseif ($row->guardianData && $row->guardianData->file_id_number) {
                    $fileId = $row->guardianData->file_id_number;
                }
                if ($fileId) {
                    $approvedAccount = \App\Models\GuardianBankAccount::where('guardian_registration', $fileId)->where('check_account', 1)->first();
                    if ($approvedAccount && $approvedAccount->iban_usd) {
                        return $approvedAccount->iban_usd;
                    }
                }
                return '-';
            })
            ->addColumn('actions', function ($row) {
                return view('admin.dashboard.sponsorships.partials.actions', compact('row'))->render();
            })
            ->rawColumns(['sponsor_name', 'sponsorship_status', 'sponsorship_status_dropdown', 'remaining_days', 'bank_account_numbers', 'actions', 'identity_number', 'guardian_identity', 'account_holder_id'])
            ->filter(function ($query) {
                self::applyRequestFilters($query);
                self::applyDeathStatusFilter($query);
            });
    }

    /**
     * فرز بحالة المكفول نفسه: الوفاة تُقرأ من رقم هوية المكفول وحده، من اتحاد
     * المصادر الثلاثة (dead_people وadditional_deceased وdeaths_list).
     * خارج applyRequestFilters لأن التصدير والتغيير الجماعي يبقيان على كل الصفوف.
     */
    public static function applyDeathStatusFilter($query): void
    {
        $mode = request()->input('death_status');
        if (!in_array($mode, ['deceased', 'alive'], true)) {
            return;
        }

        $identities = (clone $query)->pluck('identity_number');
        // نفس الخريطة التي يلوّن بها الجدول خلاياه، فلا يختلف الفلتر عمى تراه العين.
        $labels = DeceasedIdentityIndex::fullLabels();

        // القيم كما هي مخزّنة في قائمة لا مفاتيح: المفتاح الرقمي يتحوّل إلى int في PHP،
        // فتقارن MySQL العمود النصي عدديًا ويتجاهل فهرس identity_number.
        $dead = [];
        foreach ($identities as $identity) {
            $value = (string) $identity;
            if (DeceasedIdentityIndex::label($value, $labels) !== null) {
                $dead[] = $value;
            }
        }
        $dead = array_values(array_unique($dead));

        if ($mode === 'deceased') {
            $query->whereIn('sponsorships.identity_number', $dead);

            return;
        }

        $query->where(function ($q) use ($dead): void {
            $q->whereNotIn('sponsorships.identity_number', $dead)
                ->orWhereNull('sponsorships.identity_number');
        });
    }

    /**
     * معرّفات حالات الكفالة المختارة في الفلتر: قيمة مفردة أو مصفوفة.
     * القيم غير الرقمية تُتجاهل حتى لا يُفتح الفلتر بالخطأ على كل الصفوف.
     */
    public static function statusFilterIds(): array
    {
        $ids = [];
        foreach ((array) request()->get('sponsorship_status_id') as $value) {
            if (is_scalar($value) && ctype_digit((string) $value)) {
                $ids[] = (int) $value;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * تطبيق فلاتر الصفحة الحالية على أي استعلام (نفس منطق عرض جدول الكفالات)
     * يقرأ من request: sponsor_id, sponsorship_type_id, sponsorship_status_id, search[value]
     */
    public static function applyRequestFilters($query): void
    {
        try {
                    // ============================================
                    // فلاتر المؤسسة الكافلة
                    // ============================================
                    if (request()->has('sponsor_id') && !empty(request()->get('sponsor_id'))) {
                        $sponsorId = request()->get('sponsor_id');
                        $query->whereHas('sponsors', function($q) use ($sponsorId) {
                            $q->where('sponsors.id', $sponsorId);
                        });
                    }

                // ============================================
                // فلاتر نوع الكفالة
                // ============================================
                if (request()->has('sponsorship_type_id') && !empty(request()->get('sponsorship_type_id'))) {
                    $query->where('sponsorship_type_id', request()->get('sponsorship_type_id'));
                }

                // ============================================
                // فلاتر حالة الكفالة (واحد أو أكثر)
                // ============================================
                $statusIds = self::statusFilterIds();
                if ($statusIds) {
                    $query->whereIn('sponsorship_status_id', $statusIds);
                }

                // ============================================
                // فلتر البحث النصي الذكي مع normalization
                // ============================================
                if (request()->has('search') && !empty(request()->get('search')['value'])) {
                    $searchTerm = request()->get('search')['value'];

                    // استخدام helper function لتطبيع البحث
                    $searchData = extractSearchTerms($searchTerm);
                    $normalizedTerm = $searchData['normalized'];
                    $searchWords = $searchData['words'];

                    if (!empty($searchWords)) {
                        $query->where(function ($q) use ($searchWords, $normalizedTerm, $searchTerm) {
                            // البحث في جدول sponsorships - جميع الأعمدة
                            $q->where(function ($subQ) use ($searchWords, $normalizedTerm, $searchTerm) {
                                // البحث في أرقام الملفات وأرقام الهوية (بدون normalization)
                                $subQ->where('internal_file_number', 'LIKE', "%{$searchTerm}%")
                                    ->orWhere('external_file_number', 'LIKE', "%{$searchTerm}%")
                                    ->orWhere('identity_number', 'LIKE', "%{$searchTerm}%")
                                    ->orWhere('guardian_identity_number', 'LIKE', "%{$searchTerm}%");

                                // البحث في الأسماء والنصوص (مع normalization)
                                if (!empty($normalizedTerm)) {
                                    $subQ->orWhereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(sponsoring_organization), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$normalizedTerm}%"])
                                        ->orWhereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(orphan_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$normalizedTerm}%"])
                                        ->orWhereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(guardian_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$normalizedTerm}%"])
                                        ->orWhereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(notes), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$normalizedTerm}%"]);
                                }

                                // البحث في التواريخ (بدون normalization)
                                $subQ->orWhere('sponsorship_start_date', 'LIKE', "%{$searchTerm}%")
                                    ->orWhere('sponsorship_end_date', 'LIKE', "%{$searchTerm}%");

                                // البحث في مدة الكفالة (رقمي)
                                if (is_numeric($searchTerm)) {
                                    $subQ->orWhere('sponsorship_duration_months', $searchTerm);
                                }
                            })
                            // البحث في relationData (البيانات المرتبطة عبر relation_id_number) - بحث ذكي مع normalization
                            ->orWhereHas('relationData', function ($dataQ) use ($searchWords, $normalizedTerm, $searchTerm) {
                                $dataQ->where(function ($dq) use ($searchWords, $normalizedTerm, $searchTerm) {
                                    // البحث في رقم الهوية ورقم الملف (بدون normalization)
                                    $dq->where('data_id_number', 'LIKE', "%{$searchTerm}%")
                                       ->orWhere('file_id_number', 'LIKE', "%{$searchTerm}%");

                                    // البحث في الأسماء (مع normalization)
                                    if (!empty($searchWords)) {
                                        // البحث بكل كلمة على حدة
                                        foreach ($searchWords as $word) {
                                            $dq->orWhereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_first_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$word}%"])
                                               ->orWhereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_father_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$word}%"])
                                               ->orWhereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_grand_father_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$word}%"])
                                               ->orWhereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_family_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$word}%"]);
                                        }

                                        // البحث بالاسم الكامل المطبع
                                        if (!empty($normalizedTerm) && count($searchWords) >= 2) {
                                            $firstName = $searchWords[0];
                                            $lastName = end($searchWords);

                                            // بحث دقيق: الاسم الأول + الأخير
                                            $dq->orWhere(function ($nameQ) use ($firstName, $lastName) {
                                                $nameQ->whereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_first_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$firstName}%"])
                                                      ->whereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_family_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$lastName}%"]);
                                            });

                                            // بحث بديل: الاسم الأول + اسم الأب
                                            $dq->orWhere(function ($nameQ) use ($firstName, $lastName) {
                                                $nameQ->whereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_first_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$firstName}%"])
                                                      ->whereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_father_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$lastName}%"]);
                                            });
                                        }
                                    }
                                });
                            })
                            // البحث في جدول data (المعيلين - guardianData) - بحث ذكي مع normalization
                            ->orWhereHas('guardianData', function ($dataQ) use ($searchWords, $normalizedTerm, $searchTerm) {
                                $dataQ->where(function ($dq) use ($searchWords, $normalizedTerm, $searchTerm) {
                                    // البحث في رقم الهوية ورقم الملف (بدون normalization)
                                    $dq->where('data_id_number', 'LIKE', "%{$searchTerm}%")
                                       ->orWhere('file_id_number', 'LIKE', "%{$searchTerm}%");

                                    // البحث في الأسماء (مع normalization)
                                    if (!empty($searchWords)) {
                                        // البحث بكل كلمة على حدة
                                        foreach ($searchWords as $word) {
                                            $dq->orWhereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_first_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$word}%"])
                                               ->orWhereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_father_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$word}%"])
                                               ->orWhereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_grand_father_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$word}%"])
                                               ->orWhereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_family_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$word}%"]);
                                        }

                                        // البحث بالاسم الكامل المطبع
                                        if (count($searchWords) >= 2) {
                                            $firstName = $searchWords[0];
                                            $lastName = end($searchWords);

                                            // بحث دقيق: الاسم الأول + الأخير
                                            $dq->orWhere(function ($nameQ) use ($firstName, $lastName) {
                                                $nameQ->whereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_first_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$firstName}%"])
                                                      ->whereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_family_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$lastName}%"]);
                                            });
                                        }

                                        // البحث بثلاث كلمات (دقيق جداً)
                                        if (count($searchWords) >= 3) {
                                            $firstName = $searchWords[0];
                                            $middleName = $searchWords[1];
                                            $lastName = end($searchWords);

                                            $dq->orWhere(function ($nameQ) use ($firstName, $middleName, $lastName) {
                                                $nameQ->whereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_first_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$firstName}%"])
                                                      ->whereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_father_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$middleName}%"])
                                                      ->whereRaw('REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(data_family_name), "أ", "ا"), "إ", "ا"), "آ", "ا"), "ى", "ي"), "ة", "ه") LIKE ?', ["%{$lastName}%"]);
                                            });
                                        }
                                    }
                                });
                            });
                        });
                    }
                }
                } catch (\Exception $e) {
                    Log::error('❌ خطأ في البحث بـ DataTable', [
                        'error' => $e->getMessage(),
                        'search' => request()->get('search'),
                        'line' => $e->getLine()
                    ]);
                }
    }

    public function query(Sponsorship $model): QueryBuilder
    {
        return $model->newQuery()
            ->with([
                'sponsor',
                'sponsors',
                'sponsorshipType',
                'sponsorshipStatus',
                'creator',
                'guardianData',
                'guardianData.city',
                'guardianData.province',
                'relationData',
                'relationData.city',
                'relationData.province'
            ])
            ->select('sponsorships.*');
    }

    public function html(): HtmlBuilder
    {
        return $this->builder()
                    ->setTableId('sponsorships-table')
                    ->columns($this->getColumns())
                    ->minifiedAjax()
                    ->orderBy(0, 'desc')
                    // «إظهار … من أصل …» يجاور «أظهر … مدخلات» في الصف الأعلى، والترقيم يبقى أسفل الجدول
                    ->dom('<"row"<"col-sm-12 col-md-5 d-flex flex-wrap align-items-center gap-3"li><"col-sm-12 col-md-7 text-end"B>><"row"<"col-sm-12"tr>><"row"<"col-sm-12"p>>')
                    ->buttons([
                        ['extend' => 'excel', 'text' => '<i class="fa fa-file-excel"></i> Excel', 'className' => 'btn btn-success btn-sm buttons-excel d-none', 'exportOptions' => ['columns' => ':visible:not(.no-export)']],
                        ['extend' => 'colvis', 'text' => '<i class="fa fa-columns"></i> التحكم بالأعمدة', 'className' => 'btn btn-secondary btn-sm'],
                    ])
                    ->parameters([
                        'createdRow' => DeceasedIdentityIndex::createdRowOption(),
                        'language' => [
                            'url' => asset('admin/assets/plugins/custom/datatables/i18n/ar.json')
                        ],
                        'pageLength' => 25,
                        'lengthMenu' => [[10, 25, 50, 100, -1], [10, 25, 50, 100, 'الكل']],
                        'responsive' => true,
                        'autoWidth' => false,
                        'processing' => true,
                        'serverSide' => true,
                    ]);
    }

    public function getColumns(): array
    {
        return [
            Column::make('orphan_name')->title('الإسم'),
            Column::make('identity_number')->title('رقم الهوية'),
            Column::make('guardian_name')->title('إسم المعيل'),
            Column::computed('guardian_identity')->title('رقم هوية المعيل')->orderable(false)->searchable(false),
            Column::computed('sponsor_name')->title('إسم المؤسسة الكافلة')->orderable(false)->searchable(false),
            Column::computed('sponsoring_organization')->title('إسم الكافل'),
            Column::make('internal_file_number')->title('رقم الملف الداخلي'),
            Column::make('external_file_number')->title('رقم الملف الخارجي'),
            Column::computed('sponsorship_duration')->title('مدة الكفالة')->orderable(false)->searchable(false),
            Column::computed('sponsorship_period')->title('فترة الكفالة')->orderable(false)->searchable(false),
            Column::computed('sponsorship_type')->title('نوع الكفالة')->orderable(false)->searchable(false),
            Column::computed('sponsorship_status')->title('حالة الكفالة (نص)')->orderable(false)->searchable(false)->visible(false)->addClass('no-export'),
            Column::computed('sponsorship_status_dropdown')->title('حالة الكفالة')->orderable(false)->searchable(false)->addClass('no-export'),
            Column::computed('actions')
                ->title('الإجراءات')
                ->orderable(false)
                ->searchable(false)
                ->exportable(false)
                ->printable(false)
                ->addClass('no-export')
                ->width(150),
            // ✅ تم حذف عمود المحافظة والحفاظ على عمودي المدينة والعنوان
            Column::computed('city')->title('المدينة')->orderable(false)->searchable(false),
            Column::computed('address')->title('العنوان')->orderable(false)->searchable(false),
            Column::computed('bank_name')->title('إسم البنك')->orderable(false)->searchable(false),
            Column::computed('account_holder_name')->title('إسم صاحب الحساب')->orderable(false)->searchable(false),
            Column::computed('account_holder_id')->title('رقم هوية صاحب الحساب')->orderable(false)->searchable(false),
            Column::computed('account_phone')->title('رقم الجوال المربوط بالحساب')->orderable(false)->searchable(false),
            Column::computed('bank_account_numbers')->title('أرقام الحساب البنكي')->orderable(false)->searchable(false)->addClass('no-export'),
            Column::computed('iban_shekel_export')->title('حساب شيكل')->orderable(false)->searchable(false)->visible(false),
            Column::computed('iban_usd_export')->title('حساب دولار')->orderable(false)->searchable(false)->visible(false),
            Column::computed('remaining_days')->title('المتبقي')->orderable(false)->searchable(false),
                Column::make('created_at')->title('تاريخ الإضافة'),
        ];
    }

    protected function filename(): string
    {
        return 'Sponsorships_' . date('YmdHis');
    }
}
