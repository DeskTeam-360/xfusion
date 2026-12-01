<?php

namespace App\Livewire\Table;

use App\Models\WpGfEntry;
use Livewire\Component;
use Livewire\WithPagination;

class Master extends Component
{
    use WithPagination;

    public $model;
    public $name;
    public $modelId;
    public $dataId;
    public $param1;
    public $param2;
    public $param3;
    public $data;
    public $dateSearch = false;
    public $extras = false;

    /** Most rows "All" shows at once. */
    public const ALL_ROWS_LIMIT = 1000;

    public $perPage = 10;
    public $sortField = "id";
    public $sortAsc = false;
    public $search = '';
    protected $paginationTheme = 'tailwind';
    protected $listeners = ["deleteItem" => "delete_item", 'delete' => 'delete','trash'=>'trash','trashItem'=>'trash_item'];

    // A new search, filter or page size starts again at page 1 (it used to stay on e.g. page 8 and show nothing).
    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingPerPage(): void
    {
        $this->resetPage();
    }

    public function updatingParam1(): void
    {
        $this->resetPage();
    }

    public function updatingParam2(): void
    {
        $this->resetPage();
    }

    public function updatingParam3(): void
    {
        $this->resetPage();
    }

    public function sortBy($field)
    {
        if ($this->sortField === $field) {
            $this->sortAsc = !$this->sortAsc;
        } else {
            $this->sortAsc = true;
        }

        $this->sortField = $field;
    }



    public function deleteItem($id)
    {
        $this->data = $this->model::find($id);
        if (!$this->data) {
            $this->dispatch("deleteResult", ["status" => false, "message" => "Failed to remove " . $this->name]);
            return;
        }
        $this->dispatch('swal:confirm', data:[
            'icon' => 'warning',
            'title' => 'Are you sure you want to delete this item?',
            'confirmText' => 'Delete',
            'method' => 'delete',
        ]);
    }

    public function trashItem($id)
    {
        $this->data = WpGfEntry::find($id);
        if (!$this->data) {
            $this->dispatch("deleteResult", ["status" => false, "message" => "Failed to remove data"]);
            return;
        }
        $this->dispatch('swal:confirm', data:[
            'icon' => 'warning',
            'title' => 'Are you sure you want to delete this item?',
            'confirmText' => 'Delete',
            'method' => 'trash',
        ]);
    }

    public function trash()
    {
//        $wf = WpGfEntry::find($id);
        $this->data->status = 'trash';
        $this->data->save();
        $this->toastAlert('success','Successfully deleted data');
        $this->render();
    }

    public function toastAlert($icon,$text)
    {
        $this->dispatch('swal:alert', data:[
            'icon' => $icon,
            'title' => $text,
        ]);
    }

    public function delete()
    {
        try {
            $this->data->delete();
            $this->dispatch('swal:alert', data:[
                'icon' => 'success',
                'title' => 'Successfully deleted data',
            ]);
        }catch (\Exception $e){
            $this->dispatch('swal:alert', data:[
                'icon' => 'error',
                'title' => 'Failed to delete data',
            ]);
        }


    }


    public function render()
    {
        $data = $this->get_pagination_data();
        return view('livewire.table.master', $data);
    }

    public function get_pagination_data()
    {
        $this->model = "\App\Repository\View\\$this->name";
        $this->model = new $this->model();
        $data = $this->model::tableSearch(['query' => $this->search, 'param1' => $this->param1, 'param2' => $this->param2, 'param3' => $this->param3])
            ->orderBy($this->sortField, $this->sortAsc ? 'asc' : 'desc');
        $truncated = false;
        $total = null;
        if ($this->perPage == -1) {
            // "All" on a big table (the activity log has ~4,800 rows) ran out of time/memory and answered 500.
            // Show at most this many, and say so.
            $total = (clone $data)->toBase()->getCountForPagination();
            $truncated = $total > self::ALL_ROWS_LIMIT;
            $data = $data->limit(self::ALL_ROWS_LIMIT)->get();
        } else {
            $data = $data->paginate($this->perPage);
        }

        $return = $this->model::tableView();
        $return["datas"] = $data;
        $return["truncated"] = $truncated;
        $return["total"] = $total;
        return $return;
    }

}
