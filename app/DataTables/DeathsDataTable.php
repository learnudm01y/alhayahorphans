<?php

namespace App\DataTables;

use App\Models\DeathRecord;
use App\Services\DeathRegistryMergeService;
use App\Support\DeceasedIdentityIndex;
use Illuminate\Database\Eloquent\Builder as QueryBuilder;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Services\DataTable;

class DeathsDataTable extends DataTable
{
    public function dataTable(QueryBuilder $query): EloquentDataTable
    {
        return (new EloquentDataTable($query))
            ->editColumn('civil_matched', fn ($row) => match ((int) $row->civil_matched) {
                // 1 مطابقة وُسِمَت، 2 سجل أُنشئ له في persons — لا يُقرأان واحداً:
                // الثاني معنى لم يكن موجوداً قبل الدمج، وصاحبه يحتاج مراجعة بياناته.
                DeathRegistryMergeService::MATCH_FLAGGED => '<span class="badge bg-success">مدموج</span>',
                DeathRegistryMergeService::MATCH_CREATED => '<span class="badge bg-info">سُجِّل في السجل المدني</span>',
                default => '<span class="badge bg-secondary">غير مدموج</span>',
            })
            ->editColumn('status', function ($row) {
                $badge = match ((string) $row->status) {
                    DeathRecord::STATUS_DEAD  => 'bg-danger',
                    DeathRecord::STATUS_ALIVE => 'bg-success',
                    default                   => 'bg-warning text-dark',
                };
                $label = ($row->status === null || trim((string) $row->status) === '') ? '—' : $row->status;

                return '<span class="badge ' . $badge . '">' . e($label) . '</span>';
            })
            ->addColumn('full_name', fn ($row) => $row->name ?: '—')
            ->editColumn('identity_number', fn ($row) => DeceasedIdentityIndex::cell($row->identity_number, DeceasedIdentityIndex::fullLabels()))
            ->addColumn('action', function ($row) {
                $deleteUrl = route('civil-registry.deaths.destroy', $row->id);
                $warn = 'سيُحذف السجل وتُلغى وسم الوفاة في السجل المدني لهذه الهوية.';

                return '
                    <form action="' . $deleteUrl . '" method="POST" style="display:inline;" onsubmit="return confirm(\'' . e($warn, ENT_QUOTES) . ' متابعة؟\');">
                        ' . csrf_field() . '
                        ' . method_field('DELETE') . '
                        <button type="submit" class="btn btn-sm btn-danger"><i class="bi bi-trash"></i> حذف</button>
                    </form>
                ';
            })
            ->rawColumns(['civil_matched', 'status', 'identity_number', 'action'])
            ->setRowId('id');
    }

    /**
     * يعرض كل سجلات deaths_list حسب الفلتر المطلوب من شريط الحالات في الشاشة.
     * 'all' (الافتراضي) يعرض المتوفين والاحياء والحالات غير المفهومة معاً.
     */
    public function query(): QueryBuilder
    {
        return DeathRecord::query()
            ->statusKey(DeathRecord::statusKey(request()->input('status')))
            ->identityNumber(request()->input('identity'))
            ->select([
                'deaths_list.id',
                'deaths_list.identity_number',
                'deaths_list.name',
                'deaths_list.status',
                'deaths_list.civil_matched',
                'deaths_list.source_file',
                'deaths_list.created_at',
            ])
            ->orderByDesc('deaths_list.id');
    }

    public function html(): \Yajra\DataTables\Html\Builder
    {
        return $this->builder()
            ->setTableId('deaths-table')
            ->columns($this->getColumns())
            ->minifiedAjax()
            ->processing(true)
            ->serverSide(true)
            ->orderBy(0, 'desc')
            ->pageLength(10)
            ->responsive(true)
            ->autoWidth(false)
            ->parameters([
                'createdRow' => DeceasedIdentityIndex::createdRowOption(),
                'searching'   => true,
                'searchDelay' => 500,
                'stateSave'   => true,
                'lengthMenu'  => [10, 25, 50, 100],
                'select'      => false,
            ])
            ->buttons(['excel', 'csv', 'pdf', 'print', 'reset', 'reload']);
    }

    protected function getColumns(): array
    {
        return [
            \Yajra\DataTables\Html\Column::make('identity_number')->title('رقم الهوية')->searchable(true)->orderable(true)->className('text-center'),
            \Yajra\DataTables\Html\Column::make('full_name')->title('الاسم')->searchable(false)->orderable(false)->className('text-center'),
            \Yajra\DataTables\Html\Column::make('status')->title('الحالة')->searchable(false)->orderable(false)->className('text-center'),
            \Yajra\DataTables\Html\Column::make('civil_matched')->title('الدمج مع السجل المدني')->searchable(false)->orderable(false)->className('text-center'),
            \Yajra\DataTables\Html\Column::make('source_file')->title('الملف المصدر')->searchable(false)->orderable(false)->className('text-center'),
            \Yajra\DataTables\Html\Column::make('created_at')->title('تاريخ الإضافة')->searchable(false)->orderable(false)->className('text-center'),
            \Yajra\DataTables\Html\Column::computed('action')
                ->title('الإجراءات')
                ->exportable(false)
                ->printable(false)
                ->width(120)
                ->addClass('text-center'),
        ];
    }

    protected function filename(): string
    {
        return 'Deaths_' . date('YmdHis');
    }
}
