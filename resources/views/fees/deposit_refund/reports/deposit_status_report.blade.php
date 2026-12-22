@extends('layout')
@section('container')
<div id="page-wrapper">
    <div class="container-fluid">
        <div class="row bg-title">
            <div class="col-lg-3 col-md-4 col-sm-4 col-xs-12">
                <h4 class="page-title">Deposit Status Report</h4>
            </div>
        </div>

        @php
            $grade_id = $standard_id = $division_id = '';
            $deposit_status = $data['deposit_status'] ?? '';
            $admission_year = $data['admission_year'] ?? '';
        @endphp

        <div class="card">
            <form action="{{ route('deposit_status_report_show') }}" method="post">
                @csrf
                <div class="row" style="padding:15px;">
                    {{ App\Helpers\SearchChain('4', 'single', 'grade,std,div', $grade_id, $standard_id, $division_id) }}

                    <div class="col-md-3 form-group">
                        <label>Admission Year:</label>
                        <select name="admission_year" class="form-control">
                            <option value="">All Years</option>
                            @foreach(session('academicYears', []) as $year)
                                <option value="{{ $year->syear }}" {{ $admission_year == $year->syear ? 'selected' : '' }}>
                                    {{ $year->syear }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-3 form-group">
                        <label>Deposit Status:</label>
                        <select name="deposit_status" class="form-control">
                            <option value="">-Select-</option>
                            <option value="paid"   {{ $deposit_status == 'paid'   ? 'selected' : '' }}>Paid</option>
                            <option value="unpaid" {{ $deposit_status == 'unpaid' ? 'selected' : '' }}>Unpaid</option>
                        </select>
                    </div>

                    <div class="col-md-12 form-group">
                        <center>
                            <button type="submit" name="submit" class="btn btn-success">Search</button>
                        </center>
                    </div>
                </div>
            </form>
        </div>

        @if(isset($data['rows']))
        @php
            $rows = $data['rows'];
            $grand_deposit = array_sum(array_column($rows, 'deposit_amt'));
            $grand_paid    = array_sum(array_column($rows, 'paid_deposit_amt'));
            $grand_unpaid  = array_sum(array_column($rows, 'unpaid_amt'));
        @endphp
        <div class="card">
            <div class="col-lg-12 col-sm-12 col-xs-12">
                <div class="table-responsive">
                    <table id="example" class="table table-striped">
                        <thead>
                            <tr>
                                <th>SR NO.</th>
                                <th>ADMISSION YEAR</th>
                                <th>ENROLLMENT NO.</th>
                                <th>STUDENT NAME</th>
                                <th>BRANCH / SEMESTER / DIV</th>
                                <th>STUDENT MOBILE</th>
                                <th>FATHER MOBILE</th>
                                <th>DEPOSIT AMT</th>
                                <th>PAID DEPOSIT AMT</th>
                                <th>PAID DATE</th>
                                <th>UNPAID</th>
                                <th>RECEIPT NO. / REQUEST NO.</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $i => $row)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td>{{ $row['admission_year'] }}</td>
                                <td>{{ $row['enrollment_no'] }}</td>
                                <td>{{ $row['student_name'] }}</td>
                                <td>{{ trim($row['grade'].' '.$row['standard_name'].' '.$row['division_name']) }}</td>
                                <td>{{ $row['student_mobile'] }}</td>
                                <td>{{ $row['father_mobile'] }}</td>
                                <td>{{ $row['deposit_amt'] }}</td>
                                <td>{{ $row['paid_deposit_amt'] }}</td>
                                <td>{{ $row['paid_date'] }}</td>
                                <td>{{ $row['unpaid_amt'] }}</td>
                                <td>{{ $row['receipt_ref_no'] }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th><strong>Total</strong></th>
                                <th></th><th></th><th></th><th></th><th></th><th></th>
                                <th><strong>{{ $grand_deposit }}</strong></th>
                                <th><strong>{{ $grand_paid }}</strong></th>
                                <th></th>
                                <th><strong>{{ $grand_unpaid }}</strong></th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
        @endif
    </div>
</div>

@include('includes.footerJs')
<script>
$(document).ready(function () {
    var table = $('#example').DataTable({
        select: true,
        lengthMenu: [[100, 500, 1000, -1], ['100', '500', '1000', 'Show All']],
        dom: 'Bfrtip',
        columnDefs: [{ orderable: false, targets: 0 }],
        drawCallback: function () {
            this.api().column(0, { search: 'applied', order: 'applied', page: 'applied' }).nodes().each(function (cell, i) {
                cell.innerHTML = i + 1;
            });
        },
        buttons: [
            {
                extend: 'pdfHtml5',
                title: 'Deposit Status Report',
                orientation: 'landscape',
                pageSize: 'A0',
                exportOptions: { columns: ':visible' }
            },
            {
                extend: 'csv',
                text: ' CSV',
                title: 'Deposit Status Report'
            },
            {
                extend: 'excel',
                text: ' EXCEL',
                title: 'Deposit Status Report'
            },
            {
                extend: 'print',
                text: ' PRINT',
                title: 'Deposit Status Report',
                customize: function (win) {
                    $(win.document.body).prepend(`{!! App\Helpers\get_school_details("", "", "") !!}`);
                }
            },
            'pageLength'
        ]
    });

    // Column search filter row
    $('#example thead tr').clone(true).appendTo('#example thead');
    $('#example thead tr:eq(1) th').each(function (i) {
        var title = $(this).text();
        $(this).html('<input type="text" placeholder="Search ' + title + '" />');
        $('input', this).on('keyup change', function () {
            if (table.column(i).search() !== this.value) {
                table.column(i).search(this.value).draw();
            }
        });
    });
});
</script>
@include('includes.footer')
@endsection
