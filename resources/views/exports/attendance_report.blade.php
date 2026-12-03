<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Report</title>
    <style>
        body {
            font-family: sans-serif;
            font-size: 10pt;
            margin: 0;
            padding: 0;
        }
        
        .header {
            text-align: center;
            margin-bottom: 20px;
            padding: 10px;
            background: #f5f5f5;
        }
        
        h1 {
            font-size: 18pt;
            margin: 0;
            padding: 0;
            color: #333;
        }
        
        .filter-info {
            margin-bottom: 15px;
            font-size: 9pt;
            font-style: italic;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
        }
        
        table th {
            background-color: #e0e0e0;
            padding: 5px;
            font-size: 9pt;
            text-align: left;
            border: 1px solid #999;
        }
        
        table td {
            padding: 5px;
            font-size: 9pt;
            border: 1px solid #999;
        }
        
        .footer {
            font-size: 8pt;
            text-align: center;
            margin-top: 20px;
            color: #666;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Attendance Report</h1>
        <p>Generated on: {{ $date }}</p>
    </div>
    
    <div class="filter-info">
        <strong>Filters:</strong>
        @if(!empty($filters['startDate']) && !empty($filters['endDate']))
            Date Range: {{ $filters['startDate'] }} to {{ $filters['endDate'] }} |
        @endif
        
        @if(!empty($filters['divisionId']))
            <?php
                $division = \App\Models\Division::find($filters['divisionId']);
                echo "Division: " . ($division ? $division->name : 'N/A') . " | ";
            ?>
        @endif
        
        @if(!empty($filters['employeeId']))
            <?php
                $employee = \App\Models\Employee::find($filters['employeeId']);
                echo "Employee: " . ($employee ? $employee->name : 'N/A');
            ?>
        @endif
    </div>
    
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Employee Name</th>
                <th>Division</th>
                <th>Position</th>
                <th>Date</th>
                <th>Check In</th>
                <th>Check Out</th>
                <th>Work Duration</th>
                <th>Status</th>
                <th>Work Type</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($attendances as $index => $attendance)
            <tr>
                <td>{{ $index + 1 }}</td>
                <td>{{ optional($attendance->employee)->name ?? 'N/A' }}</td>
                <td>{{ optional($attendance->employee->division)->name ?? 'N/A' }}</td>
                <td>{{ optional($attendance->employee->position)->name ?? 'N/A' }}</td>
                <td>{{ \Carbon\Carbon::parse($attendance->date)->format('Y-m-d') }}</td>
                <td>{{ $attendance->check_in_time ?? 'N/A' }}</td>
                <td>{{ $attendance->check_out_time ?? 'N/A' }}</td>
                <td>{{ $attendance->work_duration ?? 'N/A' }}</td>
                <td>{{ ucfirst($attendance->status) }}</td>
                <td>{{ ucfirst($attendance->work_type ?? 'N/A') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    
    <div class="footer">
        <p>This is an automatically generated report.</p>
    </div>
</body>
</html>