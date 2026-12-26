import { OperationalReportsPage, type OperationalReportProps } from '@/components/verticals/reports/operational-reports-page';

export default function GamingReports(props: OperationalReportProps) {
    return (
        <OperationalReportsPage {...props} contextualTour="gaming" />
    );
}
