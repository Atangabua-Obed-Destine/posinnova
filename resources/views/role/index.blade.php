@extends('layouts.app')
@section('title', __('user.roles'))

@section('content')

<!-- Content Header (Page header) -->
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang( 'user.roles' )
        <small  class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang( 'user.manage_roles' )</small>
    </h1>
    <!-- <ol class="breadcrumb">
        <li><a href="#"><i class="fa fa-tachometer-alt"></i> Level</a></li>
        <li class="active">Here</li>
    </ol> -->
</section>

<!-- Main content -->
<section class="content">
    {{-- PosInnova: ready-made roles (App\Utils\ReadyRoles) --}}
    @if (! empty($ready))
        <style>
            .rr-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(250px, 1fr)); gap:12px; }
            .rr-card { display:flex; flex-direction:column; gap:8px; padding:14px; border:1px solid #e2e6ec; border-radius:12px; background:#fff; }
            .rr-card h4 { margin:0; font-size:16px; font-weight:700; color:#101828; }
            .rr-card h4 i { width:22px; color:#4338ca; }
            .rr-card p { margin:0; flex:1; font-size:13.5px; line-height:1.45; color:#475467; }
            .rr-act { display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
            .rr-act a { font-size:13px; }
        </style>
        @component('components.widget', ['class' => 'box-primary', 'title' => __('shopkit.roles_title')])
            <p style="color:#475467;">@lang('shopkit.roles_lead') @lang('shopkit.roles_branch')</p>
            <div class="rr-grid" id="ready_roles">
                @foreach ($ready as $k)
                    <div class="rr-card" data-ready="{{ $k }}">
                        <h4><i class="fas {{ \App\Utils\ReadyRoles::ICONS[$k] }}" aria-hidden="true"></i> @lang('shopkit.role_'.$k)</h4>
                        <p>@lang('shopkit.role_'.$k.'_d')</p>
                        <div class="rr-act">
                            <form method="POST" action="{{ action([\App\Http\Controllers\RoleController::class, 'ready']) }}" style="margin:0;">
                                @csrf
                                <input type="hidden" name="key" value="{{ $k }}">
                                <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-dw-btn-sm tw-text-white">@lang('shopkit.roles_add')</button>
                            </form>
                            <a href="{{ action([\App\Http\Controllers\RoleController::class, 'create']) }}?ready={{ $k }}">@lang('shopkit.roles_look')</a>
                        </div>
                    </div>
                @endforeach
            </div>
        @endcomponent
    @endif
    @component('components.widget', ['class' => 'box-primary', 'title' => __( 'user.all_roles' )])
        @can('roles.create')
            @slot('tool')
                <div class="box-tools">
                
                    <a class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-font-bold tw-text-white tw-border-none tw-rounded-full"
                    href="{{action([\App\Http\Controllers\RoleController::class, 'create'])}}">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                            class="icon icon-tabler icons-tabler-outline icon-tabler-plus">
                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                            <path d="M12 5l0 14" />
                            <path d="M5 12l14 0" />
                        </svg> @lang('messages.add')
                    </a>
                </div>
            @endslot
        @endcan
        @can('roles.view')
            <table class="table table-bordered table-striped" id="roles_table">
                <thead>
                    <tr>
                        <th>@lang( 'user.roles' )</th>
                        <th>@lang( 'messages.action' )</th>
                    </tr>
                </thead>
            </table>
        @endcan
    @endcomponent

</section>
<!-- /.content -->
@stop
@section('javascript')
<script type="text/javascript">
    //Roles table
    $(document).ready( function(){
        var roles_table = $('#roles_table').DataTable({
                    processing: true,
                    serverSide: true,
                    fixedHeader:false,
                    ajax: '/roles',
                    buttons:[],
                    columnDefs: [ {
                        "targets": 1,
                        "orderable": false,
                        "searchable": false
                    } ]
                });
        $(document).on('click', 'button.delete_role_button', function(){
            swal({
              title: LANG.sure,
              text: LANG.confirm_delete_role,
              icon: "warning",
              buttons: true,
              dangerMode: true,
            }).then((willDelete) => {
                if (willDelete) {
                    var href = $(this).data('href');
                    var data = $(this).serialize();

                    $.ajax({
                        method: "DELETE",
                        url: href,
                        dataType: "json",
                        data: data,
                        success: function(result){
                            if(result.success == true){
                                toastr.success(result.msg);
                                roles_table.ajax.reload();
                            } else {
                                toastr.error(result.msg);
                            }
                        }
                    });
                }
            });
        });
    });
</script>
@endsection
