import { OperationalReportsPage, type OperationalReportProps } from '@/components/verticals/reports/operational-reports-page';

export default function HospitalityReports(props: OperationalReportProps) {
    return (
        <OperationalReportsPage {...props} contextualTour="hospitality" />
    );
}
