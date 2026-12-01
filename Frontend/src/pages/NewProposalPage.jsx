import React from 'react';
import {useParams, Navigate, useLocation} from 'react-router-dom';
import {Loader2} from 'lucide-react';
import NewProposalForm from '../components/proposals/NewProposalForm.jsx';
import NewProposalHeader from '../components/proposals/NewProposalHeader.jsx';
import NewProposalInfoBanner from '../components/proposals/NewProposalInfoBanner.jsx';
import Card from "../components/ui/Card.jsx";
import BackButton from "../components/ui/BackButton.jsx";
import ErrorPage from "./ErrorPage.jsx";

import {useCategoryDetail} from '../hooks/categories/useCategoryQueries.js';

const NewProposalPage = ({isEdit = false}) => {
  const {categorySlug} = useParams();
  const location = useLocation();
  const {data: category, isLoading, isError, error} = useCategoryDetail(categorySlug);

  const proposalToEdit = location.state?.proposalToEdit;

  if (isEdit && !proposalToEdit) {
    return <Navigate to="/my-proposals" replace/>;
  }

  if (isLoading) {
    return (
      <div className="flex justify-center py-20">
        <Loader2 aria-hidden="true" className="animate-spin text-accent" size={48}/>
      </div>
    );
  }

  if (error?.status === 404) return <ErrorPage/>;

  if (isError || !category) {
    return <Navigate to="/" replace/>;
  }

  return (
    <>
      <BackButton/>
      <div className="mx-auto flex w-full max-w-3xl flex-col items-center py-8 px-4 sm:px-6 lg:px-8">
        <Card className="w-full p-6 sm:p-10">

          <NewProposalHeader categoryName={category.name} isEdit={isEdit}/>

          <div className="w-full">
            <NewProposalForm
              category={category}
              initialData={proposalToEdit}
              isEdit={isEdit}
            />
          </div>

          {!isEdit && <NewProposalInfoBanner/>}
        </Card>
      </div>
    </>
  );
};

export default NewProposalPage;