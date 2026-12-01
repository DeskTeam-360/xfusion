<?php

namespace App\Livewire\Form;

use Livewire\Component;

class CourseGroup extends Component
{
    public $action = 'create';
    public $title='';
    public $subTitle='';
    public $type='';
    public $tools=0;
    public $icon='';
    public $dataId;
public $optionCourseTitle;
public $optionCourseType;
public $courseLists;
    public function getRules()
    {
        return [
            'title' => 'required|string|max:255',
            'subTitle' => 'required|string|max:255',
            'type' => 'required|string|max:255',
        ];
    }

    public function mount(){
        $this->courseLists=[];
        $this->optionCourseType=[
            ['value'=>'revitalize','title'=>'Revitalize'],
            ['value'=>'sustain','title'=>'Sustain'],
            ['value'=>'transform','title'=>'Transform'],
            ['value'=>'personal_development','title'=>'Personal Development'],
            ['value'=>'leadership_development','title'=>'Leadership Development'],
        ];

        $this->optionCourseTitle = [];
        foreach (\App\Models\CourseList::get() as $cl){
            $this->optionCourseTitle[] = ['value'=>$cl->id,'title'=>$cl->course_title.'- '.$cl->page_title];
        }

        if($this->dataId!=null){
            $data = \App\Models\CourseGroup::findOrFail($this->dataId); // unknown id: 404, not a 500
            $this->courseLists=$data->courseGroupDetails->pluck('course_list_id')->toArray();
//            dd($this->courseLists);
            $this->title = $data->title;
            $this->subTitle = $data->sub_title;
            $this->type = $data->type;
            $this->tools = $data->tools;
            $this->icon = $data->icon;
        }
    }

    public function create(){
        $this->validate();
        $this->resetErrorBag();

        $cg=\App\Models\CourseGroup::create([
            'title' => $this->title,
            'sub_title' => $this->subTitle,
            'type' => $this->type,
            'icon' => $this->icon,
        ]);

        foreach($this->courseLists as $cl){
            \App\Models\CourseGroupDetail::create([
                'course_list_id' => $cl,
                'course_group_id' => $cg->id,
            ]);
        }



        $this->dispatch('swal:alert', data: [
            'icon' => 'success',
            'title' => 'Successfully added course group',
        ]);
        $this->redirect(route('course-group.index'));
    }
    public function update(){
        $this->validate();
        $this->resetErrorBag();

        \App\Models\CourseGroup::find($this->dataId)->update([
            'title' => $this->title,
            'sub_title' => $this->subTitle,
            'type' => $this->type,
            'tools'=>$this->tools,
            'icon' => $this->icon,
        ]);

        \App\Models\CourseGroupDetail::where('course_group_id', $this->dataId)->delete();

        foreach($this->courseLists as $cl){
            \App\Models\CourseGroupDetail::create([
                'course_list_id' => $cl,
                'course_group_id' => $this->dataId,
            ]);
        }

        $this->dispatch('swal:alert', data: [
            'icon' => 'success',
            'title' => 'Successfully edited course group',
        ]);
        $this->redirect(route('course-group.index'));
    }
    public function render()
    {
        return view('livewire.form.course-group');
    }
}
